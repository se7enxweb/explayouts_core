<?php
/**
 * expLayoutsCoreSpecService against real databases: drafts only, published rows never written (shared layouts
 * included), policies, invalid specs, rollback of a change that fails half way, idempotency, two changes at the same
 * time on two connections, undo/redo/revert, rules, history table install.
 *
 * Every engine gets a throwaway database of its own; the site's database is never touched:
 *   sqlite  a file next to this script (two connections need a file), removed at the end
 *   mysql   a database test_exp_spec_<pid> on the server of EXPLAYOUTS_SPEC_TEST_MYCNF (a my.cnf with a [client]
 *           user and password), dropped at the end
 *
 * Run with the kernel bootstrap, from the installation root:
 *   EXPLAYOUTS_SPEC_TEST_ENGINES=sqlite,mysql EXPLAYOUTS_SPEC_TEST_MYCNF=/root/.my.cnf \
 *     php bin/php/ezexec.php extension/explayouts_core/tests/explayoutscorespecservicetest.php
 *
 * @license GPL-2.0-or-later
 */

$specClasses = dirname( __DIR__ ) . '/classes/';
foreach ( array( 'explayoutscorelayoutservice', 'explayoutscoretransferformat', 'explayoutscoretransferreferences', 'explayoutscoretransferdiff',
                 'explayoutscoretransferimporter', 'explayoutscorezoneservice', 'explayoutscorespecformat', 'explayoutscorespecschema', 'explayoutscorespecsanitizer', 'explayoutscorespecvalidator',
                 'explayoutscorespeccatalog', 'explayoutscorespecwriter', 'explayoutscorespechistory', 'explayoutscorespectables',
                 'explayoutscorespecservice', 'explayoutscorespecdiff' ) as $file )
    require_once $specClasses . $file . '.php';

$GLOBALS['specTestFailures'] = 0;
$GLOBALS['specTestChecks'] = 0;
$GLOBALS['specTestEngine'] = '';
if ( !function_exists( 'specCheck' ) )
{
    function specCheck( $condition, $message, $detail = null )
    {
        $GLOBALS['specTestChecks']++;
        if ( !$condition )
        {
            echo 'FAIL [' . $GLOBALS['specTestEngine'] . ']: ' . $message . ( $detail !== null ? ' -- ' . json_encode( $detail, JSON_UNESCAPED_SLASHES ) : '' ) . "\n";
            $GLOBALS['specTestFailures']++;
        }
    }
}

// class_exists() without autoload: the test autoload array maps these classes to this very file
if ( !class_exists( 'SpecTestUser', false ) )
{
    class SpecTestUser
    {
        public $read;
        public $edit;

        public function __construct( $read, $edit )
        {
            $this->read = $read;
            $this->edit = $edit;
        }

        public function hasAccessTo( $module, $function )
        {
            $allowed = $module === 'explayouts_ui_api' && ( ( $function === 'read' && $this->read ) || ( $function === 'edit' && $this->edit ) );
            return array( 'accessWord' => $allowed ? 'yes' : 'no' );
        }

        public function attribute( $name )
        {
            return $name === 'contentobject_id' ? 14 : null;
        }
    }

    class SpecTestService extends expLayoutsCoreSpecService
    {
        public $events = array();
        public $hook = null;

        protected function record( $name, array $data )
        {
            $this->events[] = array( $name, $data );
        }

        protected function afterReserve( expLayoutsCoreSpecHistory $entry )
        {
            if ( $this->hook )
            {
                $hook = $this->hook;
                $this->hook = null;
                $hook( $entry );
            }
        }

        protected function validationContext( $rows, $currentSpec, $currentDocument )
        {
            $context = parent::validationContext( $rows, $currentSpec, $currentDocument );
            $context['node_exists'] = function ( $id ) { return in_array( (int)$id, array( 2, 42 ), true ); };
            $context['object_exists'] = function ( $id ) { return (int)$id === 7; };
            return $context;
        }

        public function dropCatalog()
        {
            $this->catalog = null;
        }
    }
}

if ( !function_exists( 'specTestDatabase' ) )
{
    /**
     * A connection to the throwaway database of an engine.
     */
    function specTestDatabase( $engine, array $config )
    {
        $common = array( 'use_slave_server' => false, 'slave_server' => false, 'slave_port' => false, 'slave_user' => false,
                         'slave_password' => false, 'slave_database' => false, 'charset' => 'utf-8', 'is_internal_charset' => true,
                         'builtin_encoding' => false, 'connect_retries' => 1, 'use_persistent_connection' => false );
        if ( $engine === 'sqlite' )
            return new eZSQLite3DB( $common + array( 'server' => false, 'port' => false, 'user' => false, 'password' => false,
                                                     'database' => $config['file'], 'socket' => false ) );
        return new eZMySQLiDB( $common + array( 'server' => $config['host'], 'port' => $config['port'], 'user' => $config['user'],
                                                'password' => $config['password'], 'database' => $config['database'], 'socket' => $config['socket'] ) );
    }

    function specTestPublishedFingerprints()
    {
        $out = array();
        foreach ( (array)expLayoutsLayout::fetchList( 2 ) as $layout )
        {
            $exporter = new expLayoutsCoreTransferExporter( new expLayoutsCoreTransferReferences( array() ) );
            $out[(string)$layout->attribute( 'identifier' )] = (int)$layout->attribute( 'id' ) . ':' . expLayoutsCoreSpecFormat::fingerprint( $exporter->exportLayout( $layout ) )
                . ':' . (int)$layout->attribute( 'modified' );
        }
        ksort( $out );
        return $out;
    }

    function specTestHistoryCount( $identifier )
    {
        return count( expLayoutsCoreSpecHistory::fetchByIdentifier( $identifier, 1000 ) );
    }

    function specTestSpec( array $zones, array $layout = array() )
    {
        return array( 'format' => 'exponential-layouts-spec', 'version' => 1, 'layout' => $layout ? $layout : new stdClass(), 'zones' => $zones );
    }

    /**
     * A published layout made the way the editor makes one (layout service, block service, publish).
     */
    function specTestPublished( $identifier, $type, $shared, array $blocks )
    {
        $layouts = new expLayoutsCoreLayoutService();
        $draft = $layouts->create( $identifier, ucfirst( $identifier ), $type, $shared );
        foreach ( $blocks as $zoneIdentifier => $list )
        {
            $zone = expLayoutsZone::fetchByLayoutAndIdentifier( (int)$draft->attribute( 'id' ), $zoneIdentifier, 1 );
            foreach ( $list as $position => $parameters )
            {
                $block = expLayoutsBlock::create( (int)$zone->attribute( 'id' ), (int)$draft->attribute( 'id' ), 'title', '' );
                $block->setAttribute( 'position', $position );
                $block->store();
                foreach ( $parameters as $name => $value )
                    expLayoutsBlockParameter::set( (int)$block->attribute( 'id' ), $name, $value );
            }
        }
        return $layouts->publish( (int)$draft->attribute( 'id' ) );
    }

    function specTestRun( $engine, array $config )
    {
        $GLOBALS['specTestEngine'] = $engine;
        $db = specTestDatabase( $engine, $config );
        specCheck( $db->isConnected(), 'connected' );
        eZDB::setInstance( $db );

        // the DDL of the history table for every engine (generated, not run; the schema handlers want a database set)
        foreach ( array( 'mysql', 'postgresql', 'sqlite', 'oracle' ) as $type )
        {
            $sql = expLayoutsCoreSpecTables::sql( $type );
            if ( $sql === '' )
            {
                echo "  [$engine] $type DDL: no schema handler on this installation, not checked\n";
                continue;
            }
            specCheck( stripos( $sql, 'explayouts_spec_history' ) !== false && stripos( $sql, 'explayouts_spec_history_rev' ) !== false && stripos( $sql, 'unique' ) !== false,
                "$type DDL has the table and its unique revision key", $sql );
        }

        $schemaFile = eZExtension::baseDirectory() . '/explayouts/sql/' . $engine . '/schema.sql';
        foreach ( explode( ';', file_get_contents( $schemaFile ) ) as $statement )
        {
            $statement = trim( $statement );
            if ( $statement !== '' && strpos( $statement, 'explayouts_' ) !== false )
                $db->query( $statement );
        }

        $ini = eZINI::instance( 'explayouts.ini' );
        $ini->setVariable( 'LayoutType_spec_test', 'Name', 'Spec test' );
        $ini->setVariable( 'LayoutType_spec_test', 'Zones', array( 'top', 'main', 'side' ) );
        $ini->setVariable( 'LayoutType_spec_test_b', 'Name', 'Spec test B' );
        $ini->setVariable( 'LayoutType_spec_test_b', 'Zones', array( 'main' ) );
        $ini->setVariable( 'LayoutType_spec_shared', 'Name', 'Spec shared' );
        $ini->setVariable( 'LayoutType_spec_shared', 'Zones', array( 'header', 'footer' ) );
        $ini->setVariable( 'LayoutType_spec_admin', 'Name', 'Spec admin' );
        $ini->setVariable( 'LayoutType_spec_admin', 'Zones', array( 'main' ) );
        $ini->setVariable( 'LayoutType_spec_admin', 'Group', 'admin' );

        $editor = new SpecTestService( array( 'user' => new SpecTestUser( true, true ), 'channel' => 'test' ) );
        $reader = new SpecTestService( array( 'user' => new SpecTestUser( true, false ), 'channel' => 'test' ) );
        $nobody = new SpecTestService( array( 'user' => new SpecTestUser( false, false ), 'channel' => 'test' ) );

        // ---- before the history table exists
        $r = $editor->applySpec( 'spring', specTestSpec( array() ) );
        specCheck( !$r['ok'] && $r['error']['code'] === 'not_installed', 'a change before the upgrade step is not_installed', $r );
        specCheck( expLayoutsCoreSpecTables::exists( $db ) === false, 'no history table yet' );
        $messages = array();
        specCheck( expLayoutsCoreSpecTables::install( $db, $messages ) === true, 'the table is installed', $messages );
        specCheck( expLayoutsCoreSpecTables::exists( $db ) === true, 'the table exists' );
        $messages = array();
        specCheck( expLayoutsCoreSpecTables::install( $db, $messages ) === true && strpos( implode( ' ', $messages ), 'exists already' ) !== false, 'installing again changes nothing', $messages );

        // ---- the human-made starting point
        $shared = specTestPublished( 'header_footer', 'spec_shared', true, array( 'header' => array( array( 'title' => 'Site header' ) ) ) );
        specCheck( $shared && (int)$shared->attribute( 'status' ) === 2 && $shared->isShared(), 'a published shared layout' );
        $spring = specTestPublished( 'spring', 'spec_test', false, array( 'main' => array( array( 'title' => 'Old title' ) ) ) );
        specCheck( $spring && (int)$spring->attribute( 'status' ) === 2, 'a published layout' );
        specTestPublished( 'admin_bar', 'spec_admin', false, array() );
        $springPublishedId = (int)$spring->attribute( 'id' );
        $published = specTestPublishedFingerprints();
        $editor->dropCatalog();

        // ---- policies
        $spec = specTestSpec( array( 'main' => array( 'blocks' => array( array( 'type' => 'title', 'parameters' => array( 'title' => 'New' ) ) ) ) ) );
        $r = $reader->applySpec( 'spring', $spec );
        specCheck( !$r['ok'] && $r['error']['code'] === 'access_denied', 'read only: a change is access_denied', $r );
        specCheck( $reader->events && $reader->events[0][0] === 'data.explayouts_core.spec.denied', 'the refusal is audited', $reader->events );
        $r = $nobody->getLayout( 'spring' );
        specCheck( !$r['ok'] && $r['error']['code'] === 'access_denied', 'no read: a read is access_denied' );
        $r = $nobody->blockDefinitions();
        specCheck( !$r['ok'] && $r['error']['code'] === 'access_denied', 'no read: the catalog is access_denied' );
        foreach ( array( 'undo' => array( 'spring' ), 'createDraft' => array( 'spring' ), 'setRule' => array( 'spring', array( 'targets' => array() ) ) ) as $method => $args )
        {
            $r = call_user_func_array( array( $reader, $method ), $args );
            specCheck( !$r['ok'] && $r['error']['code'] === 'access_denied', "read only: $method is access_denied", $r );
        }
        specCheck( specTestHistoryCount( 'spring' ) === 0 && !expLayoutsLayout::fetchByIdentifier( 'spring', 1 ), 'nothing written by refused calls' );

        // ---- reads
        $r = $reader->blockDefinitions( array( 'title', 'list', 'two_columns', 'nope' ) );
        specCheck( $r['ok'] && count( $r['blocks'] ) === 3 && $r['unknown'] === array( 'nope' ), 'block definitions with schemas', $r['unknown'] ?? $r );
        $title = null;
        foreach ( $r['blocks'] as $block )
            if ( $block['identifier'] === 'title' )
                $title = $block;
        specCheck( $title && isset( $title['parameters']['title']['type'] ) && isset( $title['schema']['properties']['parameters']['properties']['title'] ), 'the title block has a schema for "title"' );
        $r = $reader->layoutTypes();
        $types = array();
        foreach ( $r['layout_types'] as $type )
            $types[$type['identifier']] = $type;
        specCheck( isset( $types['spec_test'] ) && $types['spec_test']['zones'] === array( 'top', 'main', 'side' ) && $types['spec_admin']['spec_allowed'] === false, 'layout types' );
        $r = $reader->getLayout( 'spring' );
        specCheck( $r['ok'] && $r['layout']['shown'] === 'published' && $r['spec']['zones']['main']['blocks'][0]['parameters']['title'] === 'Old title', 'a layout as a spec', $r );
        $r = $reader->listLayouts();
        $listed = array_map( function ( $l ) { return $l['identifier']; }, $r['layouts'] );
        specCheck( in_array( 'spring', $listed, true ) && !in_array( 'admin_bar', $listed, true ), 'the list leaves out admin layouts', $listed );

        // ---- an admin layout is not changed
        $r = $editor->applySpec( 'admin_bar', specTestSpec( array( 'main' => array( 'blocks' => array() ) ) ) );
        specCheck( !$r['ok'] && $r['error']['code'] === 'group_not_allowed', 'admin layouts are refused', $r );

        // ---- apply: the draft is made from the published layout; the published one stays
        $full = specTestSpec( array(
            'main' => array( 'blocks' => array(
                array( 'type' => 'title', 'name' => 'Intro', 'parameters' => array( 'title' => 'Spring', 'set_container' => true ) ),
                array( 'type' => 'rich_text', 'parameters' => array( 'content' => '<p>Hello <script>x()</script><strong>world</strong></p>' ) ),
                array( 'type' => 'list', 'view_type' => 'grid', 'collection' => array( 'type' => 'manual', 'limit' => 3, 'items' => array( array( 'node' => 42 ), array( 'object' => 7 ) ) ) ),
                array( 'type' => 'two_columns', 'placeholders' => array( 'left' => array( array( 'type' => 'title', 'parameters' => array( 'title' => 'L' ) ) ),
                                                                         'right' => array( array( 'type' => 'title', 'parameters' => array( 'title' => 'R' ) ) ) ) ),
            ) ),
            'top' => array( 'link' => array( 'layout' => 'header_footer', 'zone' => 'header' ) ),
        ) );
        $r = $editor->applySpec( 'spring', $full );
        specCheck( $r['ok'] && $r['draft_created'] && $r['revision'] === 1, 'apply makes the draft, revision 1', $r );
        specCheck( isset( $r['warnings'][0]['code'] ) && $r['warnings'][0]['code'] === 'rich_text_cleaned', 'the rich text was cleaned', $r['warnings'] ?? null );
        $draft = expLayoutsLayout::fetchByIdentifier( 'spring', 1 );
        specCheck( $draft && (int)$draft->attribute( 'id' ) !== $springPublishedId, 'a draft row of its own' );
        specCheck( specTestPublishedFingerprints() === $published, 'no published layout was written' );
        $r = $reader->getLayout( 'spring', 'draft' );
        $main = $r['spec']['zones']['main']['blocks'];
        specCheck( count( $main ) === 4 && $main[3]['placeholders']['right'][0]['parameters']['title'] === 'R', 'the draft holds the spec', $main );
        specCheck( strpos( $main[1]['parameters']['content'], 'script' ) === false, 'no script stored' );
        specCheck( $main[2]['collection']['items'] === array( array( 'node' => 42 ), array( 'object' => 7 ) ), 'collection items stored', $main[2] );
        specCheck( $r['spec']['zones']['top']['link'] === array( 'layout' => 'header_footer', 'zone' => 'header' ), 'the zone links to the shared layout' );
        $topZone = expLayoutsZone::fetchByLayoutAndIdentifier( (int)$draft->attribute( 'id' ), 'top', 1 );
        specCheck( $topZone && (int)$topZone->attribute( 'linked_layout_id' ) === (int)$shared->attribute( 'id' ), 'linked to the published shared row' );
        specCheck( $r['spec']['zones']['side']['blocks'] === array(), 'a zone the spec does not list keeps what it holds (nothing)' );
        $fingerprint1 = $r['fingerprint'];
        $events = array_map( function ( $e ) { return $e[0] . ':' . $e[1]['after']['operation']; }, $editor->events );
        specCheck( in_array( 'data.explayouts_core.spec.change:apply', $events, true ), 'the change is audited', $events );

        // ---- the same spec again: nothing to write
        $r = $editor->applySpec( 'spring', $full );
        specCheck( $r['ok'] && !empty( $r['unchanged'] ) && specTestHistoryCount( 'spring' ) === 1, 'the same spec again writes nothing', $r );

        // ---- idempotency key
        $titleOnly = specTestSpec( array( 'side' => array( 'blocks' => array( array( 'type' => 'title', 'parameters' => array( 'title' => 'Side' ) ) ) ) ) );
        $r = $editor->applySpec( 'spring', $titleOnly, array( 'idempotency_key' => 'k-1' ) );
        specCheck( $r['ok'] && $r['revision'] === 2, 'a change with a key', $r );
        $again = $editor->applySpec( 'spring', $titleOnly, array( 'idempotency_key' => 'k-1' ) );
        specCheck( $again['ok'] && !empty( $again['replayed'] ) && $again['revision'] === 2, 'the same key answers the first change', $again );
        $other = $editor->applySpec( 'spring', specTestSpec( array( 'side' => array( 'blocks' => array() ) ) ), array( 'idempotency_key' => 'k-1' ) );
        specCheck( !$other['ok'] && $other['error']['code'] === 'idempotency_key_reused', 'a key is for one change', $other );
        $bad = $editor->applySpec( 'spring', $titleOnly, array( 'idempotency_key' => 'bad key!' ) );
        specCheck( !$bad['ok'] && $bad['error']['code'] === 'invalid_request', 'a key is checked' );
        $fingerprint2 = $r['fingerprint'];

        // ---- invalid specs change nothing
        $before = $reader->getLayout( 'spring' )['fingerprint'];
        foreach ( array(
            'unknown block' => specTestSpec( array( 'main' => array( 'blocks' => array( array( 'type' => 'nope' ) ) ) ) ),
            'markup in plain text' => specTestSpec( array( 'main' => array( 'blocks' => array( array( 'type' => 'title', 'parameters' => array( 'title' => '<img src=x onerror=alert(1)>' ) ) ) ) ) ),
            'raw html' => specTestSpec( array( 'main' => array( 'blocks' => array( array( 'type' => 'html', 'parameters' => array( 'content' => '<script>x</script>' ) ) ) ) ) ),
            'unknown node' => specTestSpec( array( 'main' => array( 'blocks' => array( array( 'type' => 'list', 'collection' => array( 'type' => 'manual', 'items' => array( array( 'node' => 999 ) ) ) ) ) ) ) ),
            'self link' => specTestSpec( array( 'top' => array( 'link' => array( 'layout' => 'spring', 'zone' => 'main' ) ) ) ),
            'shared flag' => specTestSpec( array(), array( 'shared' => true ) ),
            'zone of another type' => specTestSpec( array( 'header' => array( 'blocks' => array() ) ) ),
            'not json' => '{"format":',
        ) as $label => $invalid )
        {
            $r = $editor->applySpec( 'spring', $invalid );
            specCheck( !$r['ok'] && $r['error']['code'] === 'invalid_spec' && !empty( $r['errors'] ), "invalid: $label", $r );
        }
        specCheck( $reader->getLayout( 'spring' )['fingerprint'] === $before && specTestHistoryCount( 'spring' ) === 2, 'invalid specs changed nothing' );

        // ---- a change that fails half way is rolled back entirely
        $before = $reader->getLayout( 'spring' )['fingerprint'];
        $editor->catalog();
        $db->query( "UPDATE explayouts_layout SET shared = 0 WHERE identifier = 'header_footer'" );
        $half = specTestSpec( array(
            'main' => array( 'blocks' => array( array( 'type' => 'title', 'parameters' => array( 'title' => 'Half' ) ) ) ),
            'side' => array( 'link' => array( 'layout' => 'header_footer', 'zone' => 'footer' ) ),
        ) );
        $r = $editor->applySpec( 'spring', $half );
        specCheck( !$r['ok'] && $r['error']['code'] === 'write_failed', 'the second zone fails: write_failed', $r );
        specCheck( $reader->getLayout( 'spring' )['fingerprint'] === $before, 'the first zone was rolled back too' );
        specCheck( specTestHistoryCount( 'spring' ) === 2, 'no history row of the failed change' );
        $db->query( "UPDATE explayouts_layout SET shared = 1 WHERE identifier = 'header_footer'" );
        $editor->dropCatalog();

        // ---- a shared layout: its draft changes, its published row never
        $r = $editor->applySpec( 'header_footer', specTestSpec( array( 'footer' => array( 'blocks' => array( array( 'type' => 'title', 'parameters' => array( 'title' => 'Footer' ) ) ) ) ) ) );
        specCheck( $r['ok'] && $r['draft_created'], 'the draft of a shared layout', $r );
        specCheck( specTestPublishedFingerprints() === $published, 'the published shared layout is unchanged' );
        $r = $editor->getLayout( 'spring' );
        specCheck( $r['spec']['zones']['top']['link'] === array( 'layout' => 'header_footer', 'zone' => 'header' ), 'the link of spring still points at the published shared layout' );

        // ---- block operations
        $r = $editor->addBlock( 'spring', 'main/0', array( 'type' => 'title', 'parameters' => array( 'title' => 'First' ) ) );
        specCheck( $r['ok'], 'addBlock', $r );
        $r = $editor->addBlock( 'spring', 'main/99', array( 'type' => 'title', 'parameters' => array( 'title' => 'Last' ) ) );
        specCheck( $r['ok'], 'addBlock past the end appends', $r );
        $r = $editor->addBlock( 'spring', 'main/4/left/1', array( 'type' => 'title', 'parameters' => array( 'title' => 'L2' ) ) );
        specCheck( $r['ok'], 'addBlock into a placeholder', $r );
        $main = $editor->getLayout( 'spring' )['spec']['zones']['main']['blocks'];
        specCheck( $main[0]['parameters']['title'] === 'First' && end( $main )['parameters']['title'] === 'Last' && $main[4]['placeholders']['left'][1]['parameters']['title'] === 'L2', 'blocks where the paths say', $main );
        $r = $editor->moveBlock( 'spring', 'main/0', 'side/0' );
        specCheck( $r['ok'], 'moveBlock', $r );
        $spec = $editor->getLayout( 'spring' )['spec'];
        specCheck( $spec['zones']['side']['blocks'][0]['parameters']['title'] === 'First' && $spec['zones']['main']['blocks'][0]['parameters']['title'] === 'Spring', 'moved to the other zone', $spec['zones'] );
        $r = $editor->updateBlock( 'spring', 'main/0', array( 'parameters' => array( 'title' => 'Spring!', 'set_container' => null ), 'name' => 'Heading' ) );
        specCheck( $r['ok'], 'updateBlock', $r );
        $block = $editor->getLayout( 'spring' )['spec']['zones']['main']['blocks'][0];
        specCheck( $block['name'] === 'Heading' && $block['parameters'] === array( 'title' => 'Spring!' ), 'parameters merged, null removes', $block );
        $r = $editor->setCollection( 'spring', 'main/2', array( 'type' => 'dynamic', 'limit' => 5, 'query' => array( 'type' => 'children', 'parameters' => new stdClass() ) ) );
        $queries = $reader->queryTypes();
        $hasChildren = false;
        foreach ( $queries['queries'] as $query )
            $hasChildren = $hasChildren || $query['identifier'] === 'children';
        if ( $hasChildren )
        {
            specCheck( $r['ok'], 'setCollection dynamic', $r );
            $list = $editor->getLayout( 'spring' )['spec']['zones']['main']['blocks'][2];
            specCheck( $list['collection']['type'] === 'dynamic' && $list['collection']['query']['type'] === 'children' && !isset( $list['collection']['items'] ), 'the collection is dynamic', $list );
        }
        $r = $editor->updateBlock( 'spring', 'main/0', array( 'parameters' => array( 'title' => '<b>x</b>' ) ) );
        specCheck( !$r['ok'] && $r['error']['code'] === 'invalid_spec', 'a block change is validated' );
        $r = $editor->updateBlock( 'spring', 'main/0', array( 'style' => 'x' ) );
        specCheck( !$r['ok'] && $r['error']['code'] === 'invalid_request', 'unknown block change' );
        $r = $editor->removeBlock( 'spring', 'main/1' );
        specCheck( $r['ok'], 'removeBlock', $r );
        $r = $editor->removeBlock( 'spring', 'main/50' );
        specCheck( !$r['ok'] && $r['error']['code'] === 'invalid_request', 'removeBlock of no block', $r );
        $r = $editor->removeBlock( 'spring', '../main' );
        specCheck( !$r['ok'] && $r['error']['code'] === 'invalid_request', 'a malformed path', $r );

        // ---- undo and redo
        $history = $editor->history( 'spring' );
        specCheck( $history['ok'] && $history['can_undo'] && !$history['can_redo'], 'history', $history );
        $beforeRemove = $editor->history( 'spring' )['history'][0]['before'];
        $r = $editor->undo( 'spring' );
        specCheck( $r['ok'] && $r['fingerprint'] === $beforeRemove, 'undo restores the draft before the last change', $r );
        $r = $editor->redo( 'spring' );
        specCheck( $r['ok'], 'redo', $r );
        $r = $editor->redo( 'spring' );
        specCheck( !$r['ok'] && $r['error']['code'] === 'nothing_to_undo', 'nothing more to redo', $r );
        $editor->undo( 'spring' );
        $editor->undo( 'spring' );
        $r = $editor->applySpec( 'spring', specTestSpec( array( 'side' => array( 'blocks' => array() ) ) ) );
        specCheck( $r['ok'], 'a change after undo', $r );
        $r = $editor->redo( 'spring' );
        specCheck( !$r['ok'] && $r['error']['code'] === 'nothing_to_undo', 'a new change ends the redo', $r );

        // ---- undo refuses to drop work made after the change (an edit in the editor)
        $draft = expLayoutsLayout::fetchByIdentifier( 'spring', 1 );
        $zone = expLayoutsZone::fetchByLayoutAndIdentifier( (int)$draft->attribute( 'id' ), 'main', 1 );
        $blocks = expLayoutsBlock::fetchByZone( (int)$zone->attribute( 'id' ), 1 );
        expLayoutsBlockParameter::set( (int)$blocks[0]->attribute( 'id' ), 'title', 'Edited by hand' );
        $r = $editor->undo( 'spring' );
        specCheck( !$r['ok'] && $r['error']['code'] === 'conflict', 'undo after a hand edit is a conflict', $r );
        $r = $editor->undo( 'spring', array( 'force' => true ) );
        specCheck( $r['ok'], 'undo with force', $r );

        // ---- optimistic concurrency
        $current = $editor->getLayout( 'spring' );
        $r = $editor->applySpec( 'spring', $titleOnly, array( 'base_fingerprint' => str_repeat( 'a', 64 ) ) );
        specCheck( !$r['ok'] && $r['error']['code'] === 'conflict', 'a stale base fingerprint is a conflict', $r );
        $r = $editor->applySpec( 'spring', $titleOnly, array( 'base_fingerprint' => $current['fingerprint'] ) );
        specCheck( $r['ok'], 'the current base fingerprint', $r );

        // ---- a change made in the editor between the read and the write
        $editor->hook = function () {
            $d = expLayoutsLayout::fetchByIdentifier( 'spring', 1 );
            $z = expLayoutsZone::fetchByLayoutAndIdentifier( (int)$d->attribute( 'id' ), 'main', 1 );
            $b = expLayoutsBlock::fetchByZone( (int)$z->attribute( 'id' ), 1 );
            expLayoutsBlockParameter::set( (int)$b[0]->attribute( 'id' ), 'title', 'Meanwhile' );
        };
        $count = specTestHistoryCount( 'spring' );
        $r = $editor->applySpec( 'spring', specTestSpec( array( 'side' => array( 'blocks' => array() ) ) ) );
        specCheck( !$r['ok'] && $r['error']['code'] === 'conflict', 'an edit between read and write is a conflict', $r );
        specCheck( specTestHistoryCount( 'spring' ) === $count, 'nothing written' );

        // ---- two changes at the same time, on two connections
        $second = specTestDatabase( $engine, $config );
        if ( $engine === 'mysql' )
            $second->query( 'SET SESSION innodb_lock_wait_timeout = 1' );
        $other = new SpecTestService( array( 'user' => new SpecTestUser( true, true ), 'channel' => 'test2' ) );
        $outcome = null;
        $editor->hook = function () use ( $db, $second, $other, &$outcome ) {
            eZDB::setInstance( $second );
            $outcome = $other->applySpec( 'spring', specTestSpec( array( 'side' => array( 'blocks' => array( array( 'type' => 'title', 'parameters' => array( 'title' => 'B' ) ) ) ) ) ) );
            eZDB::setInstance( $db );
        };
        $count = specTestHistoryCount( 'spring' );
        $started = microtime( true );
        $r = $editor->applySpec( 'spring', specTestSpec( array( 'side' => array( 'blocks' => array( array( 'type' => 'title', 'parameters' => array( 'title' => 'A' ) ) ) ) ) ) );
        specCheck( $r['ok'], 'the first of two changes is written', $r );
        specCheck( is_array( $outcome ) && !$outcome['ok'] && $outcome['error']['code'] === 'conflict', 'the second is a conflict', $outcome );
        specCheck( specTestHistoryCount( 'spring' ) === $count + 1, 'one revision more, not two' );
        $side = $reader->getLayout( 'spring' )['spec']['zones']['side']['blocks'];
        specCheck( count( $side ) === 1 && $side[0]['parameters']['title'] === 'A', 'the draft holds the first change only', $side );
        echo "  [$engine] concurrent change answered in " . round( microtime( true ) - $started, 2 ) . " s\n";
        // and after the first one committed, the second goes through when retried
        eZDB::setInstance( $second );
        $retry = $other->applySpec( 'spring', specTestSpec( array( 'side' => array( 'blocks' => array( array( 'type' => 'title', 'parameters' => array( 'title' => 'B' ) ) ) ) ) ) );
        eZDB::setInstance( $db );
        specCheck( $retry['ok'], 'the retry of the second change is written', $retry );
        $second->close();

        // ---- create a layout, undo it, redo it
        $r = $editor->createLayout( specTestSpec( array( 'main' => array( 'blocks' => array( array( 'type' => 'title', 'parameters' => array( 'title' => 'Autumn' ) ) ) ) ),
                                                  array( 'identifier' => 'autumn', 'name' => 'Autumn', 'type' => 'spec_test_b' ) ) );
        specCheck( $r['ok'] && $r['revision'] === 1, 'createLayout', $r );
        specCheck( expLayoutsLayout::fetchByIdentifier( 'autumn', 1 ) && !expLayoutsLayout::fetchByIdentifier( 'autumn', 2 ), 'created as a draft, not published' );
        $r = $editor->createLayout( specTestSpec( array(), array( 'identifier' => 'autumn', 'type' => 'spec_test_b' ) ) );
        specCheck( !$r['ok'] && $r['error']['code'] === 'layout_exists', 'createLayout of an existing identifier', $r );
        $r = $editor->createLayout( specTestSpec( array(), array( 'identifier' => 'bar', 'type' => 'spec_admin' ) ) );
        specCheck( !$r['ok'] && $r['error']['code'] === 'invalid_spec', 'createLayout of an admin type', $r );
        $r = $editor->undo( 'autumn' );
        specCheck( $r['ok'] && $r['draft_discarded'] && !expLayoutsLayout::fetchByIdentifier( 'autumn', 1 ), 'undo of the creation removes the draft', $r );
        $r = $editor->redo( 'autumn' );
        $autumn = $editor->getLayout( 'autumn' );
        specCheck( $r['ok'] && $autumn['ok'] && $autumn['spec']['zones']['main']['blocks'][0]['parameters']['title'] === 'Autumn', 'redo makes it again', $autumn );

        // ---- a type change
        $r = $editor->applySpec( 'spring', specTestSpec( array(), array( 'type' => 'spec_test_b' ) ) );
        specCheck( !$r['ok'] && isset( $r['errors'][0]['code'] ) && $r['errors'][0]['code'] === 'type_change_drops_blocks', 'a type change that would drop blocks', $r );
        $r = $editor->applySpec( 'autumn', specTestSpec( array(), array( 'type' => 'spec_test' ) ) );
        specCheck( $r['ok'], 'a type change that drops nothing', $r );
        $zones = array_keys( $editor->getLayout( 'autumn' )['spec']['zones'] );
        sort( $zones );
        specCheck( $zones === array( 'main', 'side', 'top' ), 'the zones of the new type', $zones );

        // ---- createDraft and its undo
        specTestPublished( 'winter', 'spec_test_b', false, array( 'main' => array( array( 'title' => 'Snow' ) ) ) );
        $r = $editor->createDraft( 'winter' );
        specCheck( $r['ok'] && $r['draft_created'] && expLayoutsLayout::fetchByIdentifier( 'winter', 1 ), 'createDraft', $r );
        $r = $editor->createDraft( 'winter' );
        specCheck( $r['ok'] && !empty( $r['unchanged'] ), 'createDraft keeps an existing draft', $r );
        $r = $editor->undo( 'winter' );
        specCheck( $r['ok'] && !expLayoutsLayout::fetchByIdentifier( 'winter', 1 ) && expLayoutsLayout::fetchByIdentifier( 'winter', 2 ), 'undo discards the draft, the published layout stays', $r );

        // ---- dry run
        $count = specTestHistoryCount( 'spring' );
        $r = $editor->applySpec( 'spring', $titleOnly, array( 'dry_run' => true ) );
        specCheck( $r['ok'] && $r['dry_run'] && specTestHistoryCount( 'spring' ) === $count, 'a dry run writes nothing', $r );

        // ---- rules
        $r = $editor->setRule( 'spring', array( 'targets' => array( array( 'type' => 'node', 'value' => '42' ) ), 'enabled' => true ) );
        specCheck( !$r['ok'] && $r['error']['code'] === 'live_change_not_allowed', 'an enabled rule needs allow_live', $r );
        $r = $editor->setRule( 'spring', array( 'targets' => array() ) );
        specCheck( !$r['ok'] && $r['error']['code'] === 'invalid_spec', 'a rule needs a target', $r );
        $r = $editor->setRule( 'spring', array( 'targets' => array( array( 'type' => 'node', 'value' => '999' ) ) ) );
        specCheck( !$r['ok'] && $r['errors'][0]['code'] === 'node_not_found', 'a rule target node must exist', $r );
        $r = $editor->setRule( 'spring', array( 'targets' => array( array( 'type' => 'teleport', 'value' => 'x' ) ) ) );
        specCheck( !$r['ok'] && $r['errors'][0]['code'] === 'unknown_rule_type', 'a rule target type must be known', $r );
        $r = $editor->setRule( 'spring', array( 'targets' => array( array( 'type' => 'node', 'value' => '42' ) ), 'conditions' => array( array( 'type' => 'siteaccess', 'value' => 'site' ) ) ) );
        specCheck( $r['ok'] && $r['rule']['enabled'] === false && $r['rule']['layout_id'] === $springPublishedId, 'a rule is made disabled, for the published layout', $r );
        $ruleId = $r['rule']['id'];
        $ruleHistory = $r['history_id'];
        $r = $editor->setRule( 'spring', array( 'id' => $ruleId, 'targets' => array( array( 'type' => 'subtree', 'value' => '2' ) ) ) );
        specCheck( $r['ok'] && $r['rule']['targets'] === array( array( 'type' => 'subtree', 'value' => '2' ) ), 'a disabled rule is changed', $r );
        $r = $editor->setRule( 'spring', array( 'id' => $ruleId, 'enabled' => true ), array( 'allow_live' => true ) );
        specCheck( $r['ok'] && $r['rule']['enabled'] === true, 'enabled with allow_live (the console)', $r );
        $r = $editor->setRule( 'spring', array( 'id' => $ruleId, 'targets' => array( array( 'type' => 'node', 'value' => '2' ) ) ) );
        specCheck( !$r['ok'] && $r['error']['code'] === 'live_change_not_allowed', 'an enabled rule is not changed without allow_live', $r );
        $r = $editor->setRule( 'autumn', array( 'id' => $ruleId, 'enabled' => false ), array( 'allow_live' => true ) );
        specCheck( !$r['ok'] && $r['error']['code'] === 'not_found', 'a rule of another layout', $r );
        $r = $editor->revert( 'spring', $ruleHistory );
        specCheck( !$r['ok'] && $r['error']['code'] === 'conflict', 'reverting the creation of a rule changed since is a conflict', $r );
        $r = $editor->setRule( 'spring', array( 'id' => $ruleId, 'enabled' => false ), array( 'allow_live' => true ) );
        $last = $r['history_id'];
        $r = $editor->revert( 'spring', $last );
        specCheck( !$r['ok'] && $r['error']['code'] === 'live_change_not_allowed', 'reverting to an enabled rule needs allow_live', $r );
        $r = $editor->revert( 'spring', $last, array( 'allow_live' => true ) );
        specCheck( $r['ok'] && (int)expLayoutsRule::fetch( $ruleId )->attribute( 'enabled' ) === 1, 'rule revert with allow_live', $r );
        $r = $editor->listRules( 'spring' );
        specCheck( $r['ok'] && count( $r['rules'] ) === 1, 'listRules', $r );

        // ---- removing a link reaches the database (store() alone leaves null fields out)
        $r = $editor->applySpec( 'spring', specTestSpec( array( 'top' => array( 'link' => null, 'blocks' => array() ) ) ) );
        specCheck( $r['ok'], 'unlink through a spec', $r );
        $draft = expLayoutsLayout::fetchByIdentifier( 'spring', 1 );
        $top = expLayoutsZone::fetchByLayoutAndIdentifier( (int)$draft->attribute( 'id' ), 'top', 1 );
        specCheck( $top && !$top->isLinked(), 'the zone row is unlinked in the database' );
        $r = $editor->undo( 'spring' );
        $top = expLayoutsZone::fetchByLayoutAndIdentifier( (int)$draft->attribute( 'id' ), 'top', 1 );
        specCheck( $r['ok'] && $top && $top->isLinked(), 'undo links it again', $r );
        $zoneService = new expLayoutsCoreZoneService();
        $zoneService->unlink( (int)$top->attribute( 'id' ) );
        $reread = expLayoutsZone::fetch( (int)$top->attribute( 'id' ) );
        specCheck( $reread && !$reread->isLinked(), 'expLayoutsCoreZoneService::unlink() persists' );
        $r = $editor->undo( 'spring', array( 'force' => true ) );
        specCheck( $r['ok'], 'undo with force after a hand unlink', $r );
        $spec = $editor->getLayout( 'spring' )['spec'];
        specCheck( isset( $spec['zones']['top']['link'] ) && $spec['zones']['top']['link'] !== null, 'linked again', $spec['zones']['top'] ?? null );

        // ---- a type change that empties the zones the new type does not have, in the same change
        $r = $editor->applySpec( 'spring', specTestSpec( array( 'top' => array( 'link' => null, 'blocks' => array() ), 'side' => array( 'blocks' => array() ) ),
                                                         array( 'type' => 'spec_test_b' ) ) );
        specCheck( $r['ok'], 'a type change with the dropped zones emptied', $r );
        $spec = $editor->getLayout( 'spring' )['spec'];
        specCheck( $spec['layout']['type'] === 'spec_test_b' && array_keys( $spec['zones'] ) === array( 'main' ), 'only the zones of the new type are left', $spec['zones'] );
        $r = $editor->undo( 'spring' );
        $spec = $editor->getLayout( 'spring' )['spec'];
        $zones = array_keys( $spec['zones'] );
        sort( $zones );
        specCheck( $r['ok'] && $spec['layout']['type'] === 'spec_test' && $zones === array( 'main', 'side', 'top' ) && $spec['zones']['top']['link'] !== null, 'undo brings the type, the zones and the link back', $spec );

        // ---- the end: no published layout was written by any of it
        $after = specTestPublishedFingerprints();
        unset( $after['winter'] );
        specCheck( $after === $published, 'every published layout as it was', array( $published, $after ) );
        $statuses = $db->arrayQuery( 'SELECT COUNT(*) AS n FROM explayouts_layout WHERE status = 2' );
        specCheck( (int)$statuses[0]['n'] === 4, 'four published layouts (three made at the start, winter)', $statuses );

        // ---- publish: the explicit second step; a dry run shows what goes live, the reviewed fingerprint is published
        $ini->setVariable( 'SpecSettings', 'PublishChannels', array( 'cli' ) );
        $r = $editor->publish( 'spring' );
        specCheck( !$r['ok'] && $r['error']['code'] === 'publish_not_allowed', 'a channel not in PublishChannels[] does not publish', $r );
        $ini->setVariable( 'SpecSettings', 'PublishChannels', array( 'test', 'test2' ) );
        $r = $reader->publish( 'spring' );
        specCheck( !$r['ok'] && $r['error']['code'] === 'access_denied', 'read only: publish is access_denied', $r );
        $r = $editor->applySpec( 'spring', specTestSpec( array( 'main' => array( 'blocks' => array( array( 'type' => 'title', 'parameters' => array( 'title' => 'Published title' ) ) ) ) ) ) );
        specCheck( $r['ok'] && isset( $r['diff']['summary'] ), 'a change answers with its diff', $r );
        $reviewed = $editor->getLayout( 'spring', 'draft' );
        $publishedBefore = specTestPublishedFingerprints();
        $r = $editor->publish( 'spring', array( 'dry_run' => true ) );
        specCheck( $r['ok'] && !empty( $r['dry_run'] ) && $r['fingerprint'] === $reviewed['fingerprint'] && $r['diff']['changed'] && $r['effects'], 'a publish dry run shows what goes live', $r );
        specCheck( specTestPublishedFingerprints() === $publishedBefore && expLayoutsLayout::fetchByIdentifier( 'spring', 1 ), 'the dry run published nothing' );
        $r = $editor->publish( 'spring', array( 'base_fingerprint' => 'not-the-draft' ) );
        specCheck( !$r['ok'] && $r['error']['code'] === 'conflict', 'a draft other than the reviewed one is not published', $r );
        specCheck( specTestPublishedFingerprints() === $publishedBefore, 'the refused publish published nothing' );
        $r = $editor->publish( 'spring', array( 'base_fingerprint' => $reviewed['fingerprint'], 'idempotency_key' => 'publish-1' ) );
        specCheck( $r['ok'] && empty( $r['dry_run'] ) && $r['history_id'] > 0, 'the reviewed draft is published', $r );
        $publishedFingerprint = isset( $r['fingerprint'] ) ? $r['fingerprint'] : '';
        specCheck( !expLayoutsLayout::fetchByIdentifier( 'spring', 1 ), 'no draft is left' );
        $live = $editor->getLayout( 'spring', 'published' );
        specCheck( $live['ok'] && $live['spec']['zones']['main']['blocks'][0]['parameters']['title'] === 'Published title', 'the published layout holds the draft', $live );
        specCheck( $live['fingerprint'] === $publishedFingerprint, 'the answer has the fingerprint of the published layout' );
        $r = $editor->publish( 'spring', array( 'base_fingerprint' => $reviewed['fingerprint'], 'idempotency_key' => 'publish-1' ) );
        specCheck( $r['ok'] && !empty( $r['replayed'] ), 'the same publish again with its key is replayed', $r );
        $r = $editor->publish( 'spring', array( 'base_fingerprint' => $publishedFingerprint ) );
        specCheck( $r['ok'] && !empty( $r['unchanged'] ), 'publishing what is live already changes nothing', $r );
        $r = $editor->publish( 'spring' );
        specCheck( !$r['ok'] && $r['error']['code'] === 'no_draft', 'without a draft there is nothing to publish', $r );
        $r = $editor->undo( 'spring' );
        specCheck( !$r['ok'] && $r['error']['code'] === 'nothing_to_undo', 'nothing before a publish is undone', $r );
        $r = $editor->publish( 'admin_bar', array( 'dry_run' => true ) );
        specCheck( !$r['ok'] && $r['error']['code'] === 'group_not_allowed', 'an admin layout is not published through the service', $r );
        $r = $editor->putSpec( specTestSpec( array( 'main' => array( 'blocks' => array() ) ), array( 'identifier' => 'spring' ) ), array( 'dry_run' => true ) );
        specCheck( $r['ok'] && !empty( $r['dry_run'] ) && empty( $r['create'] ) && $r['layout'] === 'spring', 'putSpec applies to the layout the spec names', $r );
        $r = $editor->putSpec( specTestSpec( array(), array( 'identifier' => 'summer', 'type' => 'spec_test', 'name' => 'Summer' ) ), array( 'dry_run' => true ) );
        specCheck( $r['ok'] && !empty( $r['create'] ) && $r['diff']['layout'], 'putSpec creates a layout that is not there', $r );

        // ---- the history rows say who and how
        $rows = expLayoutsCoreSpecHistory::fetchByIdentifier( 'spring', 1000 );
        $channels = array_unique( array_map( function ( $row ) { return (string)$row->attribute( 'channel' ); }, $rows ) );
        sort( $channels );
        specCheck( $channels === array( 'test', 'test2' ) && (int)$rows[0]->attribute( 'user_id' ) === 14, 'channel and user recorded', $channels );
        $revisions = array_map( function ( $row ) { return (int)$row->attribute( 'revision' ); }, $rows );
        specCheck( $revisions === range( count( $rows ), 1, -1 ), 'revisions without gaps or doubles', $revisions );

        eZDB::setInstance( null );
        $db->close();
    }
}

$engines = array_filter( array_map( 'trim', explode( ',', getenv( 'EXPLAYOUTS_SPEC_TEST_ENGINES' ) ?: 'sqlite' ) ) );
// the site database is never opened: every engine gets an instance of its own

// the layout block definitions of explayouts, whatever this installation has active
$siteIni = eZINI::instance();
$active = (array)$siteIni->variable( 'ExtensionSettings', 'ActiveExtensions' );
if ( !in_array( 'explayouts', $active, true ) )
{
    $siteIni->setVariable( 'ExtensionSettings', 'ActiveExtensions', array_merge( array( 'explayouts' ), $active ) );
    eZExtension::activateExtensions( 'default' );
    eZINI::resetInstance( 'explayouts.ini' );
}
// a short wait for a lock, so the concurrency check does not wait half a minute
$siteIni->setVariable( 'DatabaseSettings', 'SQLiteCLIBusyTimeout', '1000' );
$siteIni->setVariable( 'DatabaseSettings', 'SQLiteCLITransactionWait', '2' );

foreach ( $engines as $engine )
{
    $config = array();
    $cleanup = null;
    if ( $engine === 'sqlite' )
    {
        if ( !extension_loaded( 'sqlite3' ) )
        {
            echo "SKIP sqlite: no sqlite3 extension\n";
            continue;
        }
        $config['file'] = __DIR__ . '/var-spec-' . getmypid() . '.sqlite';
        $cleanup = function () use ( $config ) {
            foreach ( array( '', '-wal', '-shm', '-journal', '.writer-lock', '.writer-queue' ) as $suffix )
                if ( is_file( $config['file'] . $suffix ) )
                    unlink( $config['file'] . $suffix );
        };
    }
    elseif ( $engine === 'mysql' )
    {
        $cnf = getenv( 'EXPLAYOUTS_SPEC_TEST_MYCNF' );
        $client = $cnf && is_readable( $cnf ) ? parse_ini_file( $cnf, true, INI_SCANNER_RAW ) : array();
        $client = isset( $client['client'] ) ? $client['client'] : array();
        if ( !isset( $client['user'] ) )
        {
            echo "SKIP mysql: EXPLAYOUTS_SPEC_TEST_MYCNF names no my.cnf with a [client] user\n";
            continue;
        }
        $config = array( 'host' => isset( $client['host'] ) ? $client['host'] : 'localhost', 'port' => isset( $client['port'] ) ? (int)$client['port'] : false,
                         'user' => $client['user'], 'password' => isset( $client['password'] ) ? trim( $client['password'], '"\'' ) : '',
                         'socket' => isset( $client['socket'] ) ? $client['socket'] : false, 'database' => 'test_exp_spec_' . getmypid() );
        $admin = new mysqli( $config['host'], $config['user'], $config['password'], '', $config['port'] ?: 3306, $config['socket'] ?: null );
        $admin->query( 'CREATE DATABASE `' . $config['database'] . '` CHARACTER SET utf8mb4' );
        $cleanup = function () use ( $admin, $config ) {
            $admin->query( 'DROP DATABASE IF EXISTS `' . $config['database'] . '`' );
            $admin->close();
        };
    }
    else
    {
        echo "SKIP $engine: not covered by this script\n";
        continue;
    }

    $checks = $GLOBALS['specTestChecks'];
    $failures = $GLOBALS['specTestFailures'];
    try
    {
        specTestRun( $engine, $config );
    }
    catch ( Throwable $e )
    {
        $GLOBALS['specTestEngine'] = $engine;
        specCheck( false, 'exception ' . get_class( $e ) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
    }
    eZDB::setInstance( null );
    if ( $cleanup )
        $cleanup();
    echo sprintf( "%s %s: %d checks, %d failures\n", $GLOBALS['specTestFailures'] > $failures ? 'FAIL' : 'PASS', $engine,
                  $GLOBALS['specTestChecks'] - $checks, $GLOBALS['specTestFailures'] - $failures );
}

echo sprintf( "%s: %d checks, %d failures\n", $GLOBALS['specTestFailures'] ? 'FAIL' : 'PASS', $GLOBALS['specTestChecks'], $GLOBALS['specTestFailures'] );
// ezexec sets exit code 1 for any return value other than 1.
return $GLOBALS['specTestFailures'] ? 0 : 1;
