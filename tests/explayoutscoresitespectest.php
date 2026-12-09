<?php
/**
 * expLayoutsCoreSiteSpecService against a real kernel database: a throwaway SQLite file with the kernel's schema and
 * clean data (share/db_schema.dba, share/db_data.dba) and the tables of explayouts and explayouts_core; the site's
 * database is never opened. Checked first (an invalid spec writes nothing), plan writes nothing, drafts first
 * (children, layouts and rules wait), --publish builds the whole site, the second run changes nothing, export gives a
 * spec that applies as unchanged, policies of the named user.
 *
 * View caching, template block caching and role caching are switched off in this process, so a publish here clears
 * no cache of the installation the script runs in.
 *
 * Run with the kernel bootstrap, from the installation root:
 *   php bin/php/ezexec.php extension/explayouts_core/tests/explayoutscoresitespectest.php
 * (EXPLAYOUTS_SITE_SPEC_CLASSES=<dir> loads the classes of another explayouts_core first, for a clone that is not
 * the installed one.)
 *
 * @license GPL-2.0-or-later
 */

$siteSpecClasses = getenv( 'EXPLAYOUTS_SITE_SPEC_CLASSES' ) ? rtrim( getenv( 'EXPLAYOUTS_SITE_SPEC_CLASSES' ), '/' ) . '/' : dirname( __DIR__ ) . '/classes/';
// the classes of this explayouts_core come first, before the installed copy: an autoloader put in front of the
// kernel's, from this extension's own class map
$siteSpecMap = include dirname( $siteSpecClasses ) . '/autoloads/explayouts_core_autoload.php';
spl_autoload_register( function ( $class ) use ( $siteSpecMap, $siteSpecClasses ) {
    if ( isset( $siteSpecMap[$class] ) )
        require_once dirname( $siteSpecClasses ) . '/' . substr( $siteSpecMap[$class], strlen( 'extension/explayouts_core/' ) );
}, true, true );

$GLOBALS['siteTestFailures'] = 0;
$GLOBALS['siteTestChecks'] = 0;
if ( !function_exists( 'siteCheck' ) )
{
    function siteCheck( $condition, $message, $detail = null )
    {
        $GLOBALS['siteTestChecks']++;
        if ( !$condition )
        {
            echo 'FAIL: ' . $message . ( $detail !== null ? ' -- ' . json_encode( $detail, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR ) : '' ) . "\n";
            $GLOBALS['siteTestFailures']++;
        }
    }

    function siteTestCount( $db, $table )
    {
        $rows = $db->arrayQuery( 'SELECT COUNT(*) AS n FROM ' . $table );
        return (int)$rows[0]['n'];
    }

    /**
     * The row counts of every table the site spec writes: content, layouts, rules.
     */
    function siteTestCounts( $db )
    {
        $out = array();
        foreach ( array( 'ezcontentobject', 'ezcontentobject_version', 'ezcontentobject_tree', 'explayouts_layout', 'explayouts_block', 'explayouts_rule', 'explayouts_rule_target' ) as $table )
            $out[$table] = siteTestCount( $db, $table );
        return $out;
    }

    /**
     * The actions of an answer as "kind id action".
     */
    function siteTestActions( array $answer )
    {
        $out = array();
        foreach ( isset( $answer['actions'] ) ? $answer['actions'] : array() as $action )
            $out[] = $action['kind'] . ' ' . $action['id'] . ' ' . $action['action'];
        return $out;
    }

    function siteTestOnly( array $answer, $action )
    {
        foreach ( isset( $answer['actions'] ) ? $answer['actions'] : array() as $entry )
            if ( $entry['action'] !== $action )
                return false;
        return true;
    }

    function siteTestSpec()
    {
        return array(
            'format' => 'exponential-site-spec',
            'version' => 1,
            'site' => array( 'identifier' => 'garden', 'name' => 'Community garden' ),
            'content' => array( 'parent' => 2, 'items' => array(
                array( 'id' => 'garden', 'class' => 'folder', 'fields' => array( 'name' => 'Community garden', 'short_description' => '<p>Forty <strong>beds</strong>.</p>' ), 'children' => array(
                    array( 'id' => 'news', 'class' => 'folder', 'fields' => array( 'name' => 'News' ), 'children' => array(
                        array( 'id' => 'opening', 'class' => 'folder', 'fields' => array( 'name' => 'The beds open', 'description' => '<h2>Workshops</h2><ul><li>Seeds</li><li>Compost</li></ul><p>See <a href="https://example.org/garden">the map</a>.</p>' ) ),
                    ) ),
                ) ),
            ) ),
            'layouts' => array(
                array(
                    'layout' => array( 'identifier' => 'garden_home', 'name' => 'Garden home', 'type' => 'layout_1' ),
                    'zones' => array( 'main' => array( 'blocks' => array(
                        array( 'type' => 'title', 'parameters' => array( 'title' => 'Welcome to the garden' ) ),
                        array( 'type' => 'rich_text', 'parameters' => array( 'content' => '<p>Come by on a Saturday.</p>' ) ),
                        array( 'type' => 'list', 'collection' => array( 'type' => 'manual', 'items' => array( array( 'node' => '@opening' ) ) ) ),
                    ) ) ),
                ),
            ),
            'rules' => array(
                array( 'layout' => 'garden_home', 'targets' => array( array( 'type' => 'node', 'value' => '@garden' ) ), 'priority' => 10 ),
            ),
        );
    }

    function siteTestRun( $file )
    {
        $common = array( 'use_slave_server' => false, 'slave_server' => false, 'slave_port' => false, 'slave_user' => false,
                         'slave_password' => false, 'slave_database' => false, 'charset' => 'utf-8', 'is_internal_charset' => true,
                         'builtin_encoding' => false, 'connect_retries' => 1, 'use_persistent_connection' => false );
        $db = new eZSQLite3DB( $common + array( 'server' => false, 'port' => false, 'user' => false, 'password' => false, 'database' => $file, 'socket' => false ) );
        siteCheck( $db->isConnected(), 'connected to the throwaway database' );
        $root = eZSys::rootDir();
        $both = array_merge( eZDbSchema::read( $root . '/share/db_schema.dba', true ), eZDbSchema::read( $root . '/share/db_data.dba', true ) );
        $handler = new eZSQLiteSchema( $both + array( 'instance' => $db, 'type' => 'sqlite' ) );
        siteCheck( $handler->insertSchema( array( 'schema' => true, 'data' => true ) ), 'kernel schema and clean data', $db->errorMessage() );
        foreach ( array( $root . '/extension/explayouts/share/db_schema.dba', dirname( $GLOBALS['siteSpecClasses'] ) . '/share/db_schema.dba' ) as $schemaFile )
        {
            $schema = eZDbSchema::read( $schemaFile, true );
            $handler = new eZSQLiteSchema( $schema + array( 'instance' => $db, 'type' => 'sqlite' ) );
            siteCheck( $handler->insertSchema( array( 'schema' => true, 'data' => false ) ), 'the tables of ' . $schemaFile, $db->errorMessage() );
        }
        eZDB::setInstance( $db );
        eZContentClass::expireCache();
        eZContentLanguage::expireCache();

        $admin = eZUser::fetch( 14 );
        $anonymous = eZUser::fetch( 10 );
        siteCheck( $admin && $anonymous, 'the administrator and the anonymous user of the clean data' );
        eZUser::setCurrentlyLoggedInUser( $admin, 14, eZUser::NO_SESSION_REGENERATE );
        $service = new expLayoutsCoreSiteSpecService( array( 'user' => $admin, 'channel' => 'cli' ) );
        $spec = siteTestSpec();

        // ---- checked first: an invalid spec changes nothing
        $before = siteTestCounts( $db );
        $bad = $spec;
        $bad['content']['items'][0]['fields']['name'] = '<script>x</script>';
        $bad['layouts'][0]['zones']['main']['blocks'][2]['collection']['items'][0]['node'] = '@nowhere';
        $r = $service->apply( $bad, array( 'publish' => true ) );
        $codes = isset( $r['errors'] ) ? array_column( $r['errors'], 'code' ) : array();
        siteCheck( !$r['ok'] && $r['error']['code'] === 'invalid_spec' && in_array( 'markup_not_allowed', $codes, true ) && in_array( 'unknown_reference', $codes, true ), 'an invalid spec is refused with every error', $r );
        siteCheck( siteTestCounts( $db ) === $before, 'the invalid spec wrote nothing' );
        $r = $service->apply( '{"format": "exponential-site-spec", "version": 2, "site": {"identifier": "x"}}' );
        siteCheck( !$r['ok'] && $r['errors'][0]['code'] === 'version_unsupported', 'an unknown version is refused', $r );

        // ---- validate and plan write nothing
        $r = $service->validate( $spec );
        siteCheck( $r['ok'] && $r['counts'] === array( 'items' => 3, 'layouts' => 1, 'rules' => 1, 'settings' => 0 ), 'the spec is valid', $r );
        $r = $service->plan( $spec, array( 'publish' => true ) );
        siteCheck( $r['ok'] && $r['dry_run'] && siteTestActions( $r ) === array( 'content garden create', 'content news create', 'content opening create', 'layout garden_home create', 'rule garden_home#0 create' ), 'the plan of a new site', siteTestActions( $r ) + array( 'r' => $r ) );
        siteCheck( siteTestCounts( $db ) === $before, 'the plan wrote nothing' );

        // ---- policies: anonymous may create nothing
        $nobody = new expLayoutsCoreSiteSpecService( array( 'user' => $anonymous, 'channel' => 'cli' ) );
        $r = $nobody->apply( $spec, array( 'publish' => true ) );
        siteCheck( !$r['ok'], 'anonymous is refused', $r );
        siteCheck( siteTestCounts( $db ) === $before, 'nothing written for anonymous' );

        // ---- drafts first: the top item is a draft, what depends on it waits
        $r = $service->apply( $spec );
        siteCheck( $r['ok'] && siteTestActions( $r ) === array( 'content garden create', 'content news waits', 'content opening waits', 'layout garden_home waits', 'rule garden_home#0 waits' ), 'a draft run', siteTestActions( $r ) + array( 'r' => $r ) );
        $object = eZContentObject::fetchByRemoteID( 'site-spec-garden-garden' );
        siteCheck( $object && (int)$object->attribute( 'status' ) === eZContentObject::STATUS_DRAFT, 'the top item is a draft with the derived remote id' );
        $afterDraft = siteTestCounts( $db );
        siteCheck( $afterDraft['ezcontentobject_tree'] === $before['ezcontentobject_tree'], 'no node for a draft' );
        $r = $service->apply( $spec );
        siteCheck( $r['ok'] && siteTestActions( $r ) === array( 'content garden unchanged', 'content news waits', 'content opening waits', 'layout garden_home waits', 'rule garden_home#0 waits' ), 'the draft run again changes nothing', siteTestActions( $r ) );
        siteCheck( siteTestCounts( $db ) === $afterDraft, 'nothing written by the second draft run' );

        // ---- --publish builds the site
        $r = $service->apply( $spec, array( 'publish' => true ) );
        siteCheck( $r['ok'], 'the publish run', $r );
        $acts = siteTestActions( $r );
        siteCheck( $acts[0] === 'content garden update' || $acts[0] === 'content garden unchanged' || $acts[0] === 'content garden publish', 'the draft of the top item is published', $acts );
        siteCheck( array_slice( $acts, 1 ) === array( 'content news create', 'content opening create', 'layout garden_home create', 'rule garden_home#0 create' ), 'the rest is created', $acts );
        $garden = eZContentObject::fetchByRemoteID( 'site-spec-garden-garden' );
        $opening = eZContentObject::fetchByRemoteID( 'site-spec-garden-opening' );
        siteCheck( $garden && (int)$garden->attribute( 'status' ) === eZContentObject::STATUS_PUBLISHED && $garden->attribute( 'main_node_id' ), 'the top item is published' );
        siteCheck( $opening && (int)$opening->attribute( 'status' ) === eZContentObject::STATUS_PUBLISHED, 'the article is published' );
        $openingNode = $opening ? (int)$opening->attribute( 'main_node_id' ) : 0;
        $newsNode = eZContentObjectTreeNode::fetch( (int)eZContentObject::fetchByRemoteID( 'site-spec-garden-news' )->attribute( 'main_node_id' ) );
        siteCheck( $newsNode && (int)$newsNode->attribute( 'parent_node_id' ) === (int)$garden->attribute( 'main_node_id' ), 'news is below the garden' );
        $map = $opening ? $opening->dataMap() : array();
        siteCheck( isset( $map['description'] ) && strpos( $map['description']->attribute( 'data_text' ), '<header>Workshops</header>' ) !== false
                   && strpos( $map['description']->attribute( 'data_text' ), '<link url_id=' ) !== false, 'the rich text is stored as XML with a registered link', isset( $map['description'] ) ? $map['description']->attribute( 'data_text' ) : null );
        $layouts = new expLayoutsCoreSpecService( array( 'user' => $admin, 'channel' => 'cli' ) );
        $layout = $layouts->getLayout( 'garden_home', 'published' );
        siteCheck( $layout['ok'] && $layout['spec']['zones']['main']['blocks'][2]['collection']['items'][0]['node'] === $openingNode, 'the layout is published and its reference is the node of the item', $layout );
        $draft = $layouts->getLayout( 'garden_home', 'draft' );
        siteCheck( !$draft['ok'], 'no draft is left' );
        $rules = $layouts->listRules( 'garden_home' );
        siteCheck( $rules['ok'] && count( $rules['rules'] ) === 1 && $rules['rules'][0]['enabled'] && (int)$rules['rules'][0]['priority'] === 10
                   && $rules['rules'][0]['targets'] === array( array( 'type' => 'node', 'value' => (string)$garden->attribute( 'main_node_id' ) ) ), 'the rule is enabled on the node of the garden', $rules );

        // ---- the second run changes nothing
        $afterPublish = siteTestCounts( $db );
        $r = $service->apply( $spec, array( 'publish' => true ) );
        siteCheck( $r['ok'] && siteTestOnly( $r, 'unchanged' ) && count( $r['actions'] ) === 5, 'the publish run again changes nothing', siteTestActions( $r ) );
        siteCheck( siteTestCounts( $db ) === $afterPublish, 'nothing written by the second publish run' );
        $r = $service->plan( $spec, array( 'publish' => true ) );
        siteCheck( $r['ok'] && siteTestOnly( $r, 'unchanged' ), 'the plan says unchanged', siteTestActions( $r ) );

        // ---- a change: one field, one block
        $changed = $spec;
        $changed['content']['items'][0]['children'][0]['fields']['name'] = 'Garden news';
        $changed['layouts'][0]['zones']['main']['blocks'][0]['parameters']['title'] = 'Welcome!';
        $r = $service->plan( $changed, array( 'publish' => true ) );
        siteCheck( $r['ok'] && siteTestActions( $r ) === array( 'content garden unchanged', 'content news update', 'content opening unchanged', 'layout garden_home update', 'rule garden_home#0 unchanged' ), 'the plan of a change', siteTestActions( $r ) );
        $r = $service->apply( $changed );
        siteCheck( $r['ok'] && siteTestActions( $r ) === array( 'content garden unchanged', 'content news update', 'content opening unchanged', 'layout garden_home update', 'rule garden_home#0 unchanged' ), 'the change as drafts', siteTestActions( $r ) );
        $live = $layouts->getLayout( 'garden_home', 'published' );
        siteCheck( $live['spec']['zones']['main']['blocks'][0]['parameters']['title'] === 'Welcome to the garden', 'the live layout keeps its title until published' );
        $r = $service->apply( $changed, array( 'publish' => true ) );
        siteCheck( $r['ok'], 'the change published', $r );
        $live = $layouts->getLayout( 'garden_home', 'published' );
        siteCheck( $live['spec']['zones']['main']['blocks'][0]['parameters']['title'] === 'Welcome!', 'the live layout has the new title' );
        $r = $service->apply( $changed, array( 'publish' => true ) );
        siteCheck( $r['ok'] && siteTestOnly( $r, 'unchanged' ), 'and again nothing', siteTestActions( $r ) );

        // ---- export gives a spec that applies as unchanged
        $export = $service->export( (int)$garden->attribute( 'main_node_id' ), array( 'site' => 'garden' ) );
        siteCheck( $export['ok'] && $export['counts']['items'] === 3 && $export['counts']['layouts'] === 1 && $export['counts']['rules'] === 1, 'export of the garden subtree', $export );
        if ( $export['ok'] )
        {
            $items = $export['spec']['content']['items'];
            siteCheck( $items[0]['id'] === 'garden' && !isset( $items[0]['remote_id'] ) && $items[0]['children'][0]['children'][0]['id'] === 'opening', 'the item ids come back from the remote ids', $items );
            siteCheck( $export['spec']['rules'][0]['targets'][0]['value'] === '@garden', 'the rule targets the item', $export['spec']['rules'] );
            siteCheck( $export['spec']['layouts'][0]['zones']['main']['blocks'][2]['collection']['items'][0]['node'] === '@opening', 'the layout names the item', $export['spec']['layouts'] );
            $r = $service->apply( json_encode( $export['spec'] ), array( 'publish' => true ) );
            siteCheck( $r['ok'] && siteTestOnly( $r, 'unchanged' ), 'the export applies as unchanged', siteTestActions( $r ) + array( 'r' => $r ) );
        }
        $whole = $service->export( 'site', array( 'site' => 'garden' ) );
        siteCheck( $whole['ok'] && $whole['counts']['items'] >= 3, 'export of the whole site', $whole['counts'] ?? $whole );

        // ---- additive: content the spec does not name stays
        $fewer = $changed;
        $fewer['content']['items'][0]['children'] = array();
        $fewer['layouts'][0]['zones']['main']['blocks'] = array_slice( $fewer['layouts'][0]['zones']['main']['blocks'], 0, 2 );
        $r = $service->apply( $fewer, array( 'publish' => true ) );
        siteCheck( $r['ok'] && eZContentObject::fetchByRemoteID( 'site-spec-garden-opening' ) && (int)eZContentObject::fetchByRemoteID( 'site-spec-garden-opening' )->attribute( 'status' ) === eZContentObject::STATUS_PUBLISHED, 'content the spec no longer names is kept', siteTestActions( $r ) );

        // ---- settings need a siteaccess
        $withSettings = $changed;
        $withSettings['settings'] = array( 'site_name' => 'Garden' );
        $r = $service->plan( $withSettings, array( 'publish' => true ) );
        $last = end( $r['actions'] );
        siteCheck( $r['ok'] && $last['kind'] === 'settings' && $last['action'] === 'waits', 'settings wait for --siteaccess', $last );

        eZDB::setInstance( null );
        $db->close();
    }
}

$GLOBALS['siteSpecClasses'] = $siteSpecClasses;
$siteIni = eZINI::instance();
$siteIni->setVariable( 'ContentSettings', 'ViewCaching', 'disabled' );
$siteIni->setVariable( 'TemplateSettings', 'TemplateCache', 'disabled' );
$siteIni->setVariable( 'RoleSettings', 'EnableCaching', 'false' );
$siteIni->setVariable( 'ContentSettings', 'StaticCache', 'disabled' );
$siteIni->setVariable( 'SearchSettings', 'SearchEngine', 'eZSearchEngine' );
$siteIni->setVariable( 'SearchSettings', 'DelayedIndexing', 'enabled' );

$file = __DIR__ . '/var-site-spec-' . getmypid() . '.sqlite';
try
{
    siteTestRun( $file );
}
catch ( Throwable $e )
{
    siteCheck( false, 'exception ' . get_class( $e ) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}
eZDB::setInstance( null );
foreach ( array( '', '-wal', '-shm', '-journal', '.writer-lock', '.writer-queue' ) as $suffix )
    if ( is_file( $file . $suffix ) )
        unlink( $file . $suffix );

echo sprintf( "%s: %d checks, %d failures\n", $GLOBALS['siteTestFailures'] ? 'FAIL' : 'PASS', $GLOBALS['siteTestChecks'], $GLOBALS['siteTestFailures'] );
// ezexec sets exit code 1 for any return value other than 1.
return $GLOBALS['siteTestFailures'] ? 0 : 1;
