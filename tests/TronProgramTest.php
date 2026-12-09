<?php
/**
 * The tron program "layouts" (tron/program.json, expLayoutsCoreTronProgram) through tron's whole stack: tools/list
 * per policy, dry runs by default, the publish of a reviewed draft only, rules kept disabled, refusals as tool
 * errors, the audit of writes, tron_plan and tron_apply. The layout service is a stand-in (no database); the service
 * itself is proven by tests/explayoutscorespecservicetest.php.
 *
 * Needs a tron checkout: TRON_DIR=/path/to/tron, else ../tron next to this repository or extension/tron next to this
 * extension. Skipped without one.
 *
 * @license GPL-2.0-or-later
 */
use PHPUnit\Framework\TestCase;

class TronProgramTest extends TestCase
{
    const READER = 101, EDITOR = 102, NOBODY = 103;

    /** @var array */
    private $f;
    /** @var TronProgramTestService */
    private $service;
    /** @var TronProgramTestContentService */
    private $content;

    public static function tronDir(): ?string
    {
        foreach ( array( getenv( 'TRON_DIR' ) ?: '', dirname( __DIR__, 2 ) . '/tron' ) as $dir )
            if ( $dir !== '' && is_file( $dir . '/autoload.php' ) && is_file( $dir . '/tests/lib/fixture.php' ) )
                return $dir;
        return null;
    }

    protected function setUp(): void
    {
        $dir = self::tronDir();
        if ( $dir === null && getenv( 'TRON_DIR' ) )
            $this->fail( 'TRON_DIR names no tron checkout: ' . getenv( 'TRON_DIR' ) );
        if ( $dir === null )
            $this->markTestSkipped( 'no tron checkout (set TRON_DIR)' );
        require_once $dir . '/autoload.php';
        require_once $dir . '/tests/lib/fixture.php';
        require_once dirname( __DIR__ ) . '/classes/explayoutscoretronprogram.php';
        require_once __DIR__ . '/lib/tronprogramtestservice.php';

        $this->service = new TronProgramTestService();
        $service = $this->service;
        $this->content = new TronProgramTestContentService();
        $content = $this->content;
        $users = array( self::READER => array( 'login' => 'reader' ), self::EDITOR => array( 'login' => 'editor' ), self::NOBODY => array( 'login' => 'nobody' ) );
        $access = new tronRoleAccessChecker(
            array( 'reader' => array( 'tron/use', 'explayouts_ui_api/read', 'content/read' ),
                   'editor' => array( 'tron/use', 'explayouts_ui_api/read', 'explayouts_ui_api/edit', 'content/read', 'content/edit' ),
                   'nobody' => array( 'tron/use' ) ),
            array( self::READER => array( 'reader' ), self::EDITOR => array( 'editor' ), self::NOBODY => array( 'nobody' ) ) );
        $this->f = TronFixture::build( array(
            'access' => $access,
            'extensions' => array( 'explayouts_core' => dirname( __DIR__ ) ),
            // a Closure given to tron's environment is a factory run once; it gives the per-user factory
            'services' => array( 'layouts.service' => function () use ( $service ) {
                return function ( int $userId ) use ( $service ) {
                    $service->userIds[] = $userId;
                    return $service;
                };
            }, 'layouts.content' => function () use ( $content ) {
                return function ( int $userId ) use ( $content ) {
                    return $content;
                };
            } ),
            'katalyst' => false,
        ) );
        // the fixture knows its own ten users; ours are added to its directory
        $reflection = new ReflectionObject( $this->f['users'] );
        foreach ( $reflection->getProperties() as $p )
        {
            if ( PHP_VERSION_ID < 80100 )
                $p->setAccessible( true );
            $v = $p->getValue( $this->f['users'] );
            if ( is_array( $v ) )
                $p->setValue( $this->f['users'], $v + $users );
        }
    }

    private function session( int $userId ): tronSession
    {
        $logins = array( self::READER => 'reader', self::EDITOR => 'editor', self::NOBODY => 'nobody' );
        return new tronSession( new tronPrincipal( $userId, $logins[$userId], 0, array( '*' ) ), 'stdio', false, '2025-11-25', 'test' );
    }

    private function call( int $userId, string $tool, array $args = array() ): array
    {
        return TronFixture::call( $this->f['server'], $this->session( $userId ), $tool, $args );
    }

    private function body( array $r ): array
    {
        $this->assertArrayHasKey( 'result', $r, json_encode( $r ) );
        $this->assertFalse( !empty( $r['result']['isError'] ), (string)$r['result']['content'][0]['text'] );
        return json_decode( $r['result']['content'][0]['text'], true );
    }

    private function refused( array $r ): string
    {
        if ( isset( $r['error'] ) )
            return (string)$r['error']['message'];
        $this->assertTrue( !empty( $r['result']['isError'] ), 'expected a refusal: ' . json_encode( $r ) );
        return (string)$r['result']['content'][0]['text'];
    }

    private function tools( int $userId ): array
    {
        $names = array();
        $params = array();
        // every page of tools/list
        for ( $page = 0; $page < 100; $page++ )
        {
            $message = array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list' ) + ( $params ? array( 'params' => $params ) : array() );
            $r = $this->f['server']->handle( $message, $this->session( $userId ) );
            $this->assertArrayHasKey( 'result', $r, json_encode( $r ) );
            foreach ( $r['result']['tools'] as $tool )
                if ( strpos( $tool['name'], 'layouts_' ) === 0 )
                    $names[$tool['name']] = $tool;
            if ( empty( $r['result']['nextCursor'] ) )
                break;
            $params = array( 'cursor' => $r['result']['nextCursor'] );
        }
        ksort( $names );
        return $names;
    }

    private static function spec( string $title ): array
    {
        return array( 'format' => 'exponential-layouts-spec', 'version' => 1, 'layout' => array( 'identifier' => 'spring' ),
                      'zones' => array( 'main' => array( 'blocks' => array( array( 'type' => 'title', 'parameters' => array( 'title' => $title ) ) ) ) ) );
    }

    public function testToolsFollowThePolicies(): void
    {
        $reads = array( 'layouts_blocks', 'layouts_content_classes', 'layouts_content_get', 'layouts_get', 'layouts_history', 'layouts_list', 'layouts_schema', 'layouts_types', 'layouts_validate' );
        $this->assertSame( $reads, array_keys( $this->tools( self::READER ) ) );
        $all = array_merge( $reads, array( 'layouts_apply', 'layouts_content_publish', 'layouts_content_put', 'layouts_plan', 'layouts_publish', 'layouts_rule_set', 'layouts_undo' ) );
        sort( $all );
        $editor = $this->tools( self::EDITOR );
        $this->assertSame( $all, array_keys( $editor ) );
        $this->assertSame( array(), $this->tools( self::NOBODY ) );
        $this->assertFalse( $editor['layouts_apply']['annotations']['readOnlyHint'] );
        $this->assertTrue( $editor['layouts_publish']['annotations']['destructiveHint'] );
        $this->assertTrue( $editor['layouts_plan']['annotations']['readOnlyHint'] );
    }

    public function testApplyIsADryRunByDefault(): void
    {
        $r = $this->body( $this->call( self::EDITOR, 'layouts_apply', array( 'spec' => self::spec( 'New' ) ) ) );
        $this->assertTrue( $r['dry_run'] );
        $this->assertSame( 'Old', $this->service->draftTitle() );
        $this->assertSame( array( self::EDITOR ), array_unique( $this->service->userIds ) );
        $this->assertTrue( $r['diff']['changed'] );
        $this->assertSame( array( 'main: ~ title "New" at 0 (parameters.title)' ), $r['diff']['lines'] );

        $r = $this->body( $this->call( self::EDITOR, 'layouts_apply', array( 'spec' => self::spec( 'New' ), 'dry_run' => false, 'idempotency_key' => 'k-1' ) ) );
        $this->assertTrue( empty( $r['dry_run'] ) );
        $this->assertSame( 'New', $this->service->draftTitle() );
        $this->assertSame( 'k-1', $this->service->lastOptions['idempotency_key'] );
        $r = $this->body( $this->call( self::EDITOR, 'layouts_apply', array( 'spec' => self::spec( 'New' ), 'dry_run' => false ) ) );
        $this->assertTrue( $r['unchanged'] );
    }

    public function testAReaderCannotWriteAndTheServiceIsNotCalled(): void
    {
        $text = $this->refused( $this->call( self::READER, 'layouts_apply', array( 'spec' => self::spec( 'New' ), 'dry_run' => false ) ) );
        $this->assertStringContainsStringIgnoringCase( 'explayouts_ui_api/edit', $text );
        $this->assertSame( array(), $this->service->calls );
        $this->refused( $this->call( self::NOBODY, 'layouts_get', array( 'layout' => 'spring' ) ) );
        $this->assertSame( array(), $this->service->calls );
    }

    public function testServiceRefusalsAreToolErrorsWithTheirCode(): void
    {
        $bad = self::spec( 'x' );
        $bad['zones']['main']['blocks'][0]['type'] = 'nope';
        $text = $this->refused( $this->call( self::EDITOR, 'layouts_apply', array( 'spec' => $bad ) ) );
        $this->assertStringContainsString( 'invalid_spec', $text );
        $this->assertSame( 'Old', $this->service->draftTitle() );
    }

    public function testPublishNeedsTheReviewedFingerprint(): void
    {
        $this->body( $this->call( self::EDITOR, 'layouts_apply', array( 'spec' => self::spec( 'Live' ), 'dry_run' => false ) ) );
        $dry = $this->body( $this->call( self::EDITOR, 'layouts_publish', array( 'layout' => 'spring' ) ) );
        $this->assertTrue( $dry['dry_run'] );
        $this->assertSame( 'Old', $this->service->publishedTitle );

        $text = $this->refused( $this->call( self::EDITOR, 'layouts_publish', array( 'layout' => 'spring', 'dry_run' => false ) ) );
        $this->assertStringContainsString( 'base_fingerprint', $text );
        $this->assertSame( 'Old', $this->service->publishedTitle );

        $this->assertStringContainsString( 'conflict', $this->refused( $this->call( self::EDITOR, 'layouts_publish', array( 'layout' => 'spring', 'dry_run' => false, 'base_fingerprint' => 'abc' ) ) ) );
        $this->assertSame( 'Old', $this->service->publishedTitle );

        $r = $this->body( $this->call( self::EDITOR, 'layouts_publish', array( 'layout' => 'spring', 'dry_run' => false, 'base_fingerprint' => $dry['fingerprint'] ) ) );
        $this->assertTrue( $r['ok'] );
        $this->assertSame( 'Live', $this->service->publishedTitle );
    }

    public function testRulesStayDisabled(): void
    {
        $rule = array( 'targets' => array( array( 'type' => 'path_prefix', 'value' => '/spring' ) ), 'enabled' => true );
        $this->assertStringContainsString( 'disabled', $this->refused( $this->call( self::EDITOR, 'layouts_rule_set', array( 'layout' => 'spring', 'rule' => $rule, 'dry_run' => false ) ) ) );
        unset( $rule['enabled'] );
        $r = $this->body( $this->call( self::EDITOR, 'layouts_rule_set', array( 'layout' => 'spring', 'rule' => $rule ) ) );
        $this->assertTrue( $r['dry_run'] );
        $this->assertSame( array(), $this->service->rules );
        $this->body( $this->call( self::EDITOR, 'layouts_rule_set', array( 'layout' => 'spring', 'rule' => $rule, 'dry_run' => false ) ) );
        $this->assertCount( 1, $this->service->rules );
        $this->assertTrue( empty( $this->service->lastOptions['allow_live'] ) );
    }

    public function testWritesAreAudited(): void
    {
        $before = count( $this->f['audit']->entries );
        $this->body( $this->call( self::EDITOR, 'layouts_apply', array( 'spec' => self::spec( 'Audited' ), 'dry_run' => false ) ) );
        $tools = array();
        foreach ( array_slice( $this->f['audit']->entries, $before ) as $entry )
            $tools[] = ( isset( $entry['target'] ) ? $entry['target'] : '' ) . ':' . ( isset( $entry['outcome'] ) ? $entry['outcome'] : '' );
        $this->assertContains( 'layouts_apply:started', $tools, json_encode( $tools ) );
        $this->assertContains( 'layouts_apply:ok', $tools, json_encode( $tools ) );
    }

    public function testPlanThenApplyThroughTron(): void
    {
        $args = array( 'spec' => self::spec( 'Planned' ), 'dry_run' => false );
        $plan = $this->body( $this->call( self::EDITOR, 'tron_plan', array( 'tool' => 'layouts_apply', 'arguments' => $args ) ) );
        $this->assertSame( 'Old', $this->service->draftTitle() );
        $this->assertNotEmpty( $plan['changes'] );
        $this->assertSame( 'block', $plan['changes'][0]['kind'] );
        $this->assertSame( 'main/0', $plan['changes'][0]['field'] );
        $applied = $this->body( $this->call( self::EDITOR, 'tron_apply', array( 'plan_id' => $plan['plan_id'], 'tool' => 'layouts_apply', 'arguments' => $args ) ) );
        $this->assertTrue( $applied['applied'] );
        $this->assertSame( 'Planned', $this->service->draftTitle() );

        // a plan whose layout changed meanwhile is refused
        $args = array( 'spec' => self::spec( 'Second' ), 'dry_run' => false );
        $plan = $this->body( $this->call( self::EDITOR, 'tron_plan', array( 'tool' => 'layouts_apply', 'arguments' => $args ) ) );
        $this->body( $this->call( self::EDITOR, 'layouts_apply', array( 'spec' => self::spec( 'Meanwhile' ), 'dry_run' => false ) ) );
        $this->refused( $this->call( self::EDITOR, 'tron_apply', array( 'plan_id' => $plan['plan_id'], 'tool' => 'layouts_apply', 'arguments' => $args ) ) );
        $this->assertSame( 'Meanwhile', $this->service->draftTitle() );
    }

    public function testUndoPreviewAndUndo(): void
    {
        $this->body( $this->call( self::EDITOR, 'layouts_apply', array( 'spec' => self::spec( 'Changed' ), 'dry_run' => false ) ) );
        $preview = $this->body( $this->call( self::EDITOR, 'layouts_undo', array( 'layout' => 'spring' ) ) );
        $this->assertTrue( $preview['dry_run'] );
        $this->assertSame( 'apply', $preview['entry']['operation'] );
        $this->assertSame( 'Changed', $this->service->draftTitle() );
        $this->body( $this->call( self::EDITOR, 'layouts_undo', array( 'layout' => 'spring', 'dry_run' => false ) ) );
        $this->assertSame( 'Old', $this->service->draftTitle() );
    }

    public function testReadsAnswerTheService(): void
    {
        $r = $this->body( $this->call( self::READER, 'layouts_get', array( 'layout' => 'spring' ) ) );
        $this->assertSame( 'Old', $r['spec']['zones']['main']['blocks'][0]['parameters']['title'] );
        $r = $this->body( $this->call( self::READER, 'layouts_blocks', array( 'types' => array( 'title' ), 'queries' => true ) ) );
        $this->assertSame( array( 'title' ), $this->service->lastArgs[0] );
        $this->assertArrayHasKey( 'queries', $r );
        $this->body( $this->call( self::READER, 'layouts_list' ) );
        $this->body( $this->call( self::READER, 'layouts_types' ) );
        $this->body( $this->call( self::READER, 'layouts_schema' ) );
        $this->body( $this->call( self::READER, 'layouts_validate', array( 'spec' => json_encode( self::spec( 'x' ) ) ) ) );
    }

    public function testContentIsADraftFirstAndPublishedExplicitly(): void
    {
        $item = array( 'remote_id' => 'spring:about', 'class' => 'folder', 'parent_node_id' => 2, 'fields' => array( 'name' => 'About' ) );
        $this->refused( $this->call( self::READER, 'layouts_content_put', array( 'item' => $item, 'dry_run' => false ) ) );
        $this->assertSame( array(), $this->content->calls );

        $r = $this->body( $this->call( self::EDITOR, 'layouts_content_put', array( 'item' => $item ) ) );
        $this->assertTrue( $r['dry_run'] );
        $this->assertSame( array(), $this->content->objects );

        $r = $this->body( $this->call( self::EDITOR, 'layouts_content_put', array( 'item' => $item, 'dry_run' => false ) ) );
        $this->assertSame( 'created', $r['action'] );
        $this->assertNull( $this->content->objects['spring:about']['published'] );
        $r = $this->body( $this->call( self::EDITOR, 'layouts_content_put', array( 'item' => $item, 'dry_run' => false ) ) );
        $this->assertSame( 'unchanged', $r['action'] );

        $this->assertStringContainsString( 'not_found', $this->refused( $this->call( self::READER, 'layouts_content_get', array( 'remote_id' => 'spring:about', 'version' => 'published' ) ) ) );
        $r = $this->body( $this->call( self::EDITOR, 'layouts_content_publish', array( 'remote_id' => 'spring:about' ) ) );
        $this->assertTrue( $r['dry_run'] );
        $this->assertNull( $this->content->objects['spring:about']['published'] );
        $r = $this->body( $this->call( self::EDITOR, 'layouts_content_publish', array( 'remote_id' => 'spring:about', 'dry_run' => false ) ) );
        $this->assertSame( 'published', $r['status'] );
        $r = $this->body( $this->call( self::READER, 'layouts_content_get', array( 'remote_id' => 'spring:about', 'version' => 'published' ) ) );
        $this->assertSame( 'About', $r['fields']['name'] );

        $bad = $item;
        $bad['fields']['name'] = '<b>x</b>';
        $this->assertStringContainsString( 'markup_not_allowed', $this->refused( $this->call( self::EDITOR, 'layouts_content_put', array( 'item' => $bad, 'dry_run' => false ) ) ) );
        $this->refused( $this->call( self::EDITOR, 'layouts_content_get', array() ) );
        $r = $this->body( $this->call( self::READER, 'layouts_content_classes', array( 'classes' => array( 'folder', 'nope' ) ) ) );
        $this->assertSame( array( 'nope' ), $r['unknown'] );
    }

    public function testContentPlanThenApply(): void
    {
        $args = array( 'item' => array( 'remote_id' => 'spring:x', 'class' => 'folder', 'parent_node_id' => 2, 'fields' => array( 'name' => 'X' ) ), 'dry_run' => false );
        $plan = $this->body( $this->call( self::EDITOR, 'tron_plan', array( 'tool' => 'layouts_content_put', 'arguments' => $args ) ) );
        $this->assertSame( 'name', $plan['changes'][0]['field'] );
        $this->assertSame( array(), $this->content->objects );
        $this->body( $this->call( self::EDITOR, 'tron_apply', array( 'plan_id' => $plan['plan_id'], 'tool' => 'layouts_content_put', 'arguments' => $args ) ) );
        $this->assertSame( 'X', $this->content->objects['spring:x']['draft']['name'] );
    }
}
