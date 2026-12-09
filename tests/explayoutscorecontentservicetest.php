<?php
/**
 * expLayoutsCoreContentService against a real kernel database: a throwaway SQLite file with the kernel's schema and
 * clean data (share/db_schema.dba, share/db_data.dba); the site's database is never opened. Drafts first, publish as
 * its own step, idempotency by remote id, policies (administrator against anonymous), checked input, dry runs that
 * write nothing, read back.
 *
 * View caching, template block caching and role caching are switched off in this process, so a publish here clears
 * no cache of the installation the script runs in.
 *
 * Run with the kernel bootstrap, from the installation root:
 *   php bin/php/ezexec.php extension/explayouts_core/tests/explayoutscorecontentservicetest.php
 *
 * @license GPL-2.0-or-later
 */

$classes = dirname( __DIR__ ) . '/classes/';
foreach ( array( 'explayoutscorespecsanitizer', 'explayoutscorecontentfields', 'explayoutscorecontentservice', 'explayoutscoresitespecxmltext' ) as $file )
    require_once $classes . $file . '.php';

$GLOBALS['contentTestFailures'] = 0;
$GLOBALS['contentTestChecks'] = 0;
if ( !function_exists( 'contentCheck' ) )
{
    function contentCheck( $condition, $message, $detail = null )
    {
        $GLOBALS['contentTestChecks']++;
        if ( !$condition )
        {
            echo 'FAIL: ' . $message . ( $detail !== null ? ' -- ' . json_encode( $detail, JSON_UNESCAPED_SLASHES ) : '' ) . "\n";
            $GLOBALS['contentTestFailures']++;
        }
    }

    function contentTestCount( $db, $table )
    {
        $rows = $db->arrayQuery( 'SELECT COUNT(*) AS n FROM ' . $table );
        return (int)$rows[0]['n'];
    }

    function contentTestRun( $file )
    {
        $common = array( 'use_slave_server' => false, 'slave_server' => false, 'slave_port' => false, 'slave_user' => false,
                         'slave_password' => false, 'slave_database' => false, 'charset' => 'utf-8', 'is_internal_charset' => true,
                         'builtin_encoding' => false, 'connect_retries' => 1, 'use_persistent_connection' => false );
        $db = new eZSQLite3DB( $common + array( 'server' => false, 'port' => false, 'user' => false, 'password' => false, 'database' => $file, 'socket' => false ) );
        contentCheck( $db->isConnected(), 'connected to the throwaway database' );
        $root = eZSys::rootDir();
        $both = array_merge( eZDbSchema::read( $root . '/share/db_schema.dba', true ), eZDbSchema::read( $root . '/share/db_data.dba', true ) );
        $handler = new eZSQLiteSchema( $both + array( 'instance' => $db, 'type' => 'sqlite' ) );
        contentCheck( $handler->insertSchema( array( 'schema' => true, 'data' => true ) ), 'kernel schema and clean data', $db->errorMessage() );
        eZDB::setInstance( $db );
        eZContentClass::expireCache();
        eZContentLanguage::expireCache();

        $admin = eZUser::fetch( 14 );
        $anonymous = eZUser::fetch( 10 );
        contentCheck( $admin && $anonymous, 'the administrator and the anonymous user of the clean data' );
        $service = new expLayoutsCoreContentService( array( 'user' => $admin, 'channel' => 'test' ) );
        $nobody = new expLayoutsCoreContentService( array( 'user' => $anonymous, 'channel' => 'test' ) );

        // ---- the class catalog
        $r = $service->classCatalog( array( 'folder', 'nope' ) );
        contentCheck( $r['ok'] && isset( $r['classes']['folder']['fields']['name'] ) && $r['unknown'] === array( 'nope' ), 'classCatalog', $r['unknown'] );
        $folder = $r['classes']['folder'];
        contentCheck( $folder['fields']['name']['datatype'] === 'ezstring' && $folder['fields']['name']['required'] && $folder['fields']['name']['supported'], 'folder/name is a required text line' );

        $item = array( 'remote_id' => 'site-spec:about', 'class' => 'folder', 'parent_node_id' => 2,
                       'fields' => array( 'name' => 'About us', 'short_name' => 'About' ) );
        $objects = contentTestCount( $db, 'ezcontentobject' );
        $nodes = contentTestCount( $db, 'ezcontentobject_tree' );

        // ---- input checks
        $bad = $item;
        $bad['fields']['name'] = '<b>About</b>';
        $r = $service->put( $bad );
        contentCheck( !$r['ok'] && $r['errors'][0]['code'] === 'markup_not_allowed' && $r['errors'][0]['path'] === '/fields/name', 'markup in a text line is refused', $r );
        $bad = $item;
        $bad['fields']['colour'] = 'red';
        $r = $service->put( $bad );
        contentCheck( !$r['ok'] && $r['errors'][0]['code'] === 'unknown_field', 'an unknown field is refused', $r );
        $bad = $item;
        unset( $bad['fields']['name'] );
        $r = $service->put( $bad );
        contentCheck( !$r['ok'] && $r['error']['code'] === 'required_field', 'a new object needs its required fields', $r );
        $r = $service->put( array( 'remote_id' => 'bad id!' ) + $item );
        contentCheck( !$r['ok'] && $r['error']['code'] === 'invalid_item', 'a bad remote id is refused', $r );
        $r = $service->put( array( 'parent_node_id' => 999999 ) + $item );
        contentCheck( !$r['ok'] && $r['error']['code'] === 'parent_not_found', 'a missing parent is refused', $r );
        $r = $service->put( array( 'class' => 'nope' ) + $item );
        contentCheck( !$r['ok'] && $r['error']['code'] === 'class_not_found', 'an unknown class is refused', $r );
        contentCheck( contentTestCount( $db, 'ezcontentobject' ) === $objects, 'nothing written by refused input' );

        // ---- policies
        $r = $nobody->put( $item );
        contentCheck( !$r['ok'] && $r['error']['code'] === 'access_denied', 'anonymous may not create in node 2', $r );
        contentCheck( contentTestCount( $db, 'ezcontentobject' ) === $objects, 'nothing written by a refused create' );

        // ---- a dry run writes nothing
        $r = $service->put( $item, array( 'dry_run' => true ) );
        contentCheck( $r['ok'] && $r['dry_run'] && $r['action'] === 'created' && $r['object_id'] === null && count( $r['diff'] ) === 2, 'a dry run of a create', $r );
        contentCheck( contentTestCount( $db, 'ezcontentobject' ) === $objects, 'the dry run wrote nothing' );

        // ---- drafts first
        $r = $service->put( $item );
        contentCheck( $r['ok'] && $r['action'] === 'created' && $r['object_id'] > 0 && $r['node_id'] === null && $r['version'] === 1 && $r['status'] === 'draft', 'created as a draft', $r );
        $objectId = $r['object_id'];
        $object = eZContentObject::fetch( $objectId );
        contentCheck( $object && (int)$object->attribute( 'status' ) === eZContentObject::STATUS_DRAFT && (string)$object->attribute( 'remote_id' ) === 'site-spec:about', 'the object is a draft with the remote id' );
        contentCheck( contentTestCount( $db, 'ezcontentobject_tree' ) === $nodes, 'no node before the publish' );
        contentCheck( $object && $object->attribute( 'name' ) === 'About', 'the name from the class pattern (<short_name|name>)', $object ? $object->attribute( 'name' ) : null );

        $r = $service->put( $item );
        contentCheck( $r['ok'] && $r['action'] === 'unchanged' && $r['diff'] === array(), 'the same item again changes nothing', $r );
        $item['fields']['short_name'] = 'About 7x';
        $r = $service->put( $item );
        contentCheck( $r['ok'] && $r['action'] === 'updated' && $r['version'] === 1 && $r['diff'][0]['field'] === 'short_name', 'the open draft is changed in place', $r );
        contentCheck( contentTestCount( $db, 'ezcontentobject_version' ) === contentTestCount( $db, 'ezcontentobject_version' ) && count( eZContentObject::fetch( $objectId )->versions() ) === 1, 'still one version' );

        // ---- a child under an unpublished parent waits
        $child = array( 'remote_id' => 'site-spec:about-team', 'class' => 'folder', 'parent_remote_id' => 'site-spec:about', 'fields' => array( 'name' => 'Team' ) );
        $r = $service->put( $child );
        contentCheck( !$r['ok'] && $r['error']['code'] === 'parent_not_published', 'a child of an unpublished parent waits', $r );

        // ---- publish is its own step
        $r = $nobody->publish( array( 'remote_id' => 'site-spec:about' ) );
        contentCheck( !$r['ok'] && $r['error']['code'] === 'access_denied', 'anonymous may not publish', $r );
        $r = $service->publish( array( 'remote_id' => 'site-spec:about' ), array( 'dry_run' => true ) );
        contentCheck( $r['ok'] && $r['dry_run'] && $r['version'] === 1, 'a publish dry run', $r );
        contentCheck( contentTestCount( $db, 'ezcontentobject_tree' ) === $nodes, 'the dry run published nothing' );
        $r = $service->publish( array( 'remote_id' => 'site-spec:about' ) );
        contentCheck( $r['ok'] && $r['status'] === 'published' && $r['node_id'] > 0 && $r['version'] === 1, 'published', $r );
        $nodeId = $r['node_id'];
        contentCheck( contentTestCount( $db, 'ezcontentobject_tree' ) === $nodes + 1, 'one node more' );
        $r = $service->publish( array( 'remote_id' => 'site-spec:about' ) );
        contentCheck( $r['ok'] && !empty( $r['unchanged'] ), 'publishing again changes nothing', $r );

        // ---- a change of published content is a new draft; the live version stays until it is published
        $r = $service->put( $item );
        contentCheck( $r['ok'] && $r['action'] === 'unchanged' && $r['published'], 'the published values again change nothing', $r );
        $item['fields']['name'] = 'About Exponential';
        $r = $service->put( $item );
        contentCheck( $r['ok'] && $r['action'] === 'updated' && $r['version'] === 2 && $r['status'] === 'draft' && $r['node_id'] === $nodeId, 'a new draft version', $r );
        $live = $service->read( (int)$nodeId, array( 'version' => 'published' ) );
        contentCheck( $live['ok'] && $live['fields']['name'] === 'About us' && $live['version'] === 1, 'the live version is unchanged', $live );
        $current = $service->read( array( 'remote_id' => 'site-spec:about' ) );
        contentCheck( $current['ok'] && $current['fields']['name'] === 'About Exponential' && $current['version'] === 2 && $current['class'] === 'folder'
                      && $current['parent_node_id'] === 2, 'read gives the open draft', $current );
        $r = $service->put( $item, array( 'publish' => true ) );
        contentCheck( $r['ok'] && $r['action'] === 'unchanged' && $r['status'] === 'published' && $r['version'] === 2, 'put with publish publishes the open draft', $r );
        $live = $service->read( (int)$nodeId, array( 'version' => 'published' ) );
        contentCheck( $live['ok'] && $live['fields']['name'] === 'About Exponential', 'version 2 is live', $live );

        // ---- now the child can be created, and published in one call
        $r = $service->put( $child, array( 'publish' => true ) );
        contentCheck( $r['ok'] && $r['action'] === 'created' && $r['status'] === 'published' && $r['node_id'] > 0, 'a child created and published', $r );
        $childNode = eZContentObjectTreeNode::fetch( $r['node_id'] );
        contentCheck( $childNode && (int)$childNode->attribute( 'parent_node_id' ) === (int)$nodeId, 'under its parent' );

        // ---- anonymous reads the published, not the drafts
        $r = $nobody->read( (int)$nodeId );
        contentCheck( $r['ok'] && $r['fields']['name'] === 'About Exponential', 'anonymous reads published content in the standard section', $r );
        $service->put( array( 'remote_id' => 'site-spec:hidden', 'class' => 'folder', 'parent_node_id' => 2, 'fields' => array( 'name' => 'Draft only' ) ) );
        $r = $nobody->read( array( 'remote_id' => 'site-spec:hidden' ) );
        contentCheck( !$r['ok'] && $r['error']['code'] === 'not_found', 'another user\'s unpublished draft answers like missing', $r );
        $r = $nobody->publish( array( 'remote_id' => 'site-spec:hidden' ) );
        contentCheck( !$r['ok'] && $r['error']['code'] === 'access_denied', 'and is not published by them', $r );

        // ---- rich text: HTML in, cleaned, stored as the internal XML, read back as HTML
        if ( class_exists( 'expLayoutsCoreSiteSpecXmlText' ) )
        {
            $rich = array( 'remote_id' => 'site-spec:about', 'fields' => array( 'short_description' => '<p>We grow <strong>vegetables</strong>.</p><script>x()</script>' ) );
            $r = $service->put( $rich, array( 'dry_run' => true ) );
            contentCheck( $r['ok'] && $r['action'] === 'updated', 'a rich text dry run', $r );
            $r = $service->put( $rich );
            contentCheck( $r['ok'] && $r['action'] === 'updated', 'rich text written to a draft', $r );
            $back = $service->read( array( 'remote_id' => 'site-spec:about' ) );
            $html = isset( $back['fields']['short_description'] ) ? $back['fields']['short_description'] : '';
            contentCheck( strpos( $html, '<strong>vegetables</strong>' ) !== false && stripos( $html, 'script' ) === false, 'read back as HTML, the script gone', $html );
            $r = $service->put( $rich );
            contentCheck( $r['ok'] && $r['action'] === 'unchanged', 'the same rich text again changes nothing', $r );
        }
        else
            echo "  rich text not checked: expLayoutsCoreSiteSpecXmlText is not there\n";

        // ---- limited policies: content/create with Class and ParentClass limitations decide where a user creates
        $role = eZRole::create( 'Content service test' );
        $role->store();
        $role->appendPolicy( 'content', 'create', array( 'Class' => array( (int)$folder['id'] ), 'ParentClass' => array( (int)$folder['id'] ) ) );
        $role->appendPolicy( 'content', 'read' );
        $role->assignToUser( 10 );
        eZRole::expireCache();
        $limited = new expLayoutsCoreContentService( array( 'user' => eZUser::fetch( 10 ), 'channel' => 'test' ) );
        $r = $limited->put( array( 'remote_id' => 'site-spec:limited', 'class' => 'folder', 'parent_node_id' => (int)$nodeId, 'fields' => array( 'name' => 'Limited' ) ), array( 'dry_run' => true ) );
        contentCheck( $r['ok'], 'a folder in a folder: allowed by Class and ParentClass', $r );
        $r = $limited->put( array( 'remote_id' => 'site-spec:limited', 'class' => 'folder', 'parent_node_id' => 5, 'fields' => array( 'name' => 'Limited' ) ), array( 'dry_run' => true ) );
        contentCheck( !$r['ok'] && $r['error']['code'] === 'access_denied', 'a folder in a user group: refused by ParentClass', $r );

        // ---- a trusted service (the console's shell account)
        $shell = new expLayoutsCoreContentService( array( 'trusted' => true, 'channel' => 'cli' ) );
        $r = $shell->put( array( 'remote_id' => 'site-spec:about', 'fields' => array( 'short_name' => 'About' ) ), array( 'dry_run' => true ) );
        contentCheck( $r['ok'] && $r['action'] === 'updated', 'trusted dry run of an update', $r );

        eZDB::setInstance( null );
        $db->close();
    }
}

$siteIni = eZINI::instance();
$siteIni->setVariable( 'ContentSettings', 'ViewCaching', 'disabled' );
$siteIni->setVariable( 'TemplateSettings', 'TemplateCache', 'disabled' );
$siteIni->setVariable( 'RoleSettings', 'EnableCaching', 'false' );
$siteIni->setVariable( 'ContentSettings', 'StaticCache', 'disabled' );
$siteIni->setVariable( 'SearchSettings', 'SearchEngine', 'eZSearchEngine' );
$siteIni->setVariable( 'SearchSettings', 'DelayedIndexing', 'enabled' );

$file = __DIR__ . '/var-content-' . getmypid() . '.sqlite';
try
{
    contentTestRun( $file );
}
catch ( Throwable $e )
{
    contentCheck( false, 'exception ' . get_class( $e ) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}
eZDB::setInstance( null );
foreach ( array( '', '-wal', '-shm', '-journal', '.writer-lock', '.writer-queue' ) as $suffix )
    if ( is_file( $file . $suffix ) )
        unlink( $file . $suffix );

echo sprintf( "%s: %d checks, %d failures\n", $GLOBALS['contentTestFailures'] ? 'FAIL' : 'PASS', $GLOBALS['contentTestChecks'], $GLOBALS['contentTestFailures'] );
// ezexec sets exit code 1 for any return value other than 1.
return $GLOBALS['contentTestFailures'] ? 0 : 1;
