<?php
/**
 * The layout spec validator: every check, every error code, the normalised result. No database.
 *
 * @license GPL-2.0-or-later
 */
use PHPUnit\Framework\TestCase;

class SpecValidatorTest extends TestCase
{
    protected static function validate( array $spec, array $context = array(), array $limits = array() )
    {
        return expLayoutsCoreSpecValidator::validate( $spec, SpecCatalogFixture::catalog( $limits ), SpecCatalogFixture::context( $context ) );
    }

    protected static function codes( array $result )
    {
        return array_map( function ( $error ) { return $error['code']; }, $result['errors'] );
    }

    public function testAValidSpecIsNormalised(): void
    {
        $result = self::validate( SpecCatalogFixture::spec( array(
            'main' => array( 'blocks' => array(
                array( 'type' => 'title', 'name' => 'Intro', 'parameters' => array( 'title' => 'Spring', 'level' => 3, 'set_container' => true ) ),
                array( 'type' => 'list', 'view_type' => 'grid', 'item_view_type' => 'card',
                       'collection' => array( 'type' => 'dynamic', 'limit' => 6, 'query' => array( 'type' => 'contents', 'parameters' => array( 'parent_location_id' => 42, 'content_types' => array( 'article' ) ) ) ) ),
                array( 'type' => 'two_columns', 'placeholders' => array(
                    'left' => array( array( 'type' => 'rich_text', 'parameters' => array( 'content' => '<p>Hello <strong>world</strong></p>' ) ) ),
                    'right' => array( array( 'type' => 'list', 'collection' => array( 'type' => 'manual', 'items' => array( array( 'node' => 42 ), array( 'object' => 7 ) ) ) ) ),
                ) ),
            ) ),
            'header' => array( 'link' => array( 'layout' => 'header_footer', 'zone' => 'header' ) ),
        ) ) );
        $this->assertTrue( $result['ok'], json_encode( $result['errors'] ) );
        $this->assertSame( array(), $result['warnings'] );
        $spec = $result['spec'];
        $this->assertSame( array( 'identifier' => 'spring', 'name' => 'Spring', 'type' => 'layout_2', 'shared' => false ), $spec['layout'] );
        $title = $spec['zones']['main']['blocks'][0];
        $this->assertSame( 'default', $title['view_type'], 'the first view type when none is given' );
        $this->assertSame( array( 'level' => '3', 'set_container' => '1', 'title' => 'Spring' ), $title['parameters'], 'stored as text, sorted' );
        $list = $spec['zones']['main']['blocks'][1];
        $this->assertSame( 'card', $list['item_view_type'] );
        $this->assertSame( array( 'content_types' => array( 'article' ), 'limit' => '10', 'only_main' => '1', 'parent_location_id' => '42' ),
            $list['collection']['query']['parameters'], 'defaults of the query filled in, lists kept as lists' );
        $this->assertSame( array( array( 'node' => 42 ), array( 'object' => 7 ) ), $spec['zones']['main']['blocks'][2]['placeholders']['right'][0]['collection']['items'] );
        $this->assertSame( array( 'layout' => 'header_footer', 'zone' => 'header' ), $spec['zones']['header']['link'] );
        $this->assertSame( array( 'zones' => 2, 'blocks' => 5, 'collections' => 2, 'items' => 2 ), $result['counts'] );
    }

    public function testTheDocumentFrame(): void
    {
        $this->assertSame( array( 'invalid_spec' ), self::codes( expLayoutsCoreSpecValidator::validate( array( 1, 2 ), SpecCatalogFixture::catalog() ) ) );
        $this->assertSame( array( 'format_unknown' ), self::codes( self::validate( array( 'format' => 'x', 'version' => 1 ) ) ) );
        $this->assertSame( array( 'version_unsupported' ), self::codes( self::validate( array( 'format' => 'exponential-layouts-spec', 'version' => 2 ) ) ) );
        $this->assertSame( array( 'version_unsupported' ), self::codes( self::validate( array( 'format' => 'exponential-layouts-spec', 'version' => '1' ) ) ) );
        $this->assertSame( array( 'unknown_property' ), self::codes( self::validate( SpecCatalogFixture::spec( array() ) + array( 'extra' => 1 ) ) ) );
        $result = self::validate( SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array( array( 'type' => 'title', 'parameters' => array( 'title' => str_repeat( 'x', 900 ) ) ) ) ) ) ), array(), array( 'max_spec_bytes' => 500 ) );
        $this->assertSame( array( 'spec_too_large' ), self::codes( $result ) );
    }

    public function testTheLayoutPart(): void
    {
        $this->assertSame( array( 'invalid_identifier' ), self::codes( self::validate( SpecCatalogFixture::spec( array(), array( 'identifier' => 'a b', 'type' => 'layout_1' ) ) ) ) );
        $this->assertSame( array( 'unknown_layout_type' ), self::codes( self::validate( SpecCatalogFixture::spec( array(), array( 'identifier' => 'a', 'type' => 'nope' ) ) ) ) );
        $this->assertSame( array( 'group_not_allowed' ), self::codes( self::validate( SpecCatalogFixture::spec( array(), array( 'identifier' => 'a', 'type' => 'admin_1' ) ) ) ) );
        $this->assertSame( array( 'invalid_name' ), self::codes( self::validate( SpecCatalogFixture::spec( array(), array( 'identifier' => 'a', 'type' => 'layout_1', 'name' => '<b>x</b>' ) ) ) ) );

        $existing = array( 'layout' => array( 'identifier' => 'spring', 'name' => 'Spring', 'type' => 'layout_2', 'group' => 'site', 'shared' => false ) );
        $this->assertSame( array( 'identifier_mismatch' ), self::codes( self::validate( SpecCatalogFixture::spec( array(), array( 'identifier' => 'autumn' ) ), $existing ) ) );
        $this->assertSame( array( 'shared_change_not_allowed' ), self::codes( self::validate( SpecCatalogFixture::spec( array(), array( 'shared' => true ) ), $existing ) ) );
        $this->assertSame( array( 'group_mismatch' ), self::codes( self::validate( SpecCatalogFixture::spec( array(), array( 'type' => 'mail_1' ) ), $existing ) ) );

        // an existing layout: everything of "layout" may be left out
        $result = self::validate( SpecCatalogFixture::spec( array(), array() ), $existing );
        $this->assertTrue( $result['ok'] );
        $this->assertSame( 'layout_2', $result['spec']['layout']['type'] );
        $result = self::validate( SpecCatalogFixture::spec( array(), array( 'type' => 'layout_1', 'name' => 'Renamed' ) ), $existing );
        $this->assertTrue( $result['ok'], 'the type may change within the group' );
    }

    public function testZonesAndLinks(): void
    {
        $this->assertSame( array( 'unknown_zone' ), self::codes( self::validate( SpecCatalogFixture::spec( array( 'sidebar' => array( 'blocks' => array() ) ) ) ) ) );
        // a zone the draft has, though its type does not define it
        $result = self::validate( SpecCatalogFixture::spec( array( 'sidebar' => array( 'blocks' => array() ) ) ), array( 'existing_zones' => array( 'sidebar' ) ) );
        $this->assertTrue( $result['ok'] );

        $link = function ( $layout, $zone, $blocks = null ) {
            $entry = array( 'link' => array( 'layout' => $layout, 'zone' => $zone ) );
            if ( $blocks !== null )
                $entry['blocks'] = $blocks;
            return SpecCatalogFixture::spec( array( 'header' => $entry ) );
        };
        $this->assertSame( array( 'link_target_unknown' ), self::codes( self::validate( $link( 'not_shared', 'header' ) ) ) );
        $this->assertSame( array( 'link_self' ), self::codes( self::validate( $link( 'spring', 'header' ) ) ) );
        $this->assertSame( array( 'link_group_mismatch' ), self::codes( self::validate( $link( 'mail_frame', 'footer' ) ) ) );
        $this->assertSame( array( 'link_zone_unknown' ), self::codes( self::validate( $link( 'header_footer', 'main' ) ) ) );
        $this->assertSame( array( 'zone_linked_has_blocks' ), self::codes( self::validate( $link( 'header_footer', 'header', array( array( 'type' => 'title' ) ) ) ) ) );
        $result = self::validate( SpecCatalogFixture::spec( array( 'header' => array( 'link' => null, 'blocks' => array() ) ) ) );
        $this->assertTrue( $result['ok'], 'link null unlinks' );
        $this->assertNull( $result['spec']['zones']['header']['link'] );
    }

    public function testBlocks(): void
    {
        $one = function ( $block ) { return SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array( $block ) ) ) ); };
        $this->assertSame( array( 'unknown_block_type' ), self::codes( self::validate( $one( array( 'type' => 'nope' ) ) ) ) );
        $this->assertSame( array( 'block_not_in_group' ), self::codes( self::validate( $one( array( 'type' => 'mail_footer' ) ) ) ) );
        $this->assertSame( array( 'unknown_view_type' ), self::codes( self::validate( $one( array( 'type' => 'list', 'view_type' => 'carousel' ) ) ) ) );
        $this->assertSame( array( 'unknown_item_view_type' ), self::codes( self::validate( $one( array( 'type' => 'list', 'item_view_type' => 'poster' ) ) ) ) );
        $this->assertSame( array( 'unknown_property' ), self::codes( self::validate( $one( array( 'type' => 'title', 'style' => 'x' ) ) ) ) );
        $this->assertSame( array( 'invalid_name' ), self::codes( self::validate( $one( array( 'type' => 'title', 'name' => "a\x07b" ) ) ) ) );
        $this->assertSame( array( 'not_a_container' ), self::codes( self::validate( $one( array( 'type' => 'title', 'placeholders' => array( 'left' => array() ) ) ) ) ) );
        $this->assertSame( array( 'unknown_placeholder' ), self::codes( self::validate( $one( array( 'type' => 'two_columns', 'placeholders' => array( 'middle' => array() ) ) ) ) ) );
        $this->assertSame( array( 'unknown_block_type' ), self::codes( self::validate( $one( array( 'name' => 'no type' ) ) ) ) );
        $this->assertSame( array( 'invalid_type' ), self::codes( self::validate( $one( 'title' ) ) ) );

        // the mail view types in a mail layout
        $mail = SpecCatalogFixture::spec( array( 'body' => array( 'blocks' => array( array( 'type' => 'title' ) ) ) ), array( 'identifier' => 'm', 'type' => 'mail_1' ) );
        $result = self::validate( $mail );
        $this->assertTrue( $result['ok'] );
        $this->assertSame( 'mail_default', $result['spec']['zones']['body']['blocks'][0]['view_type'] );
    }

    public function testDepthAndCountLimits(): void
    {
        $nested = array( 'type' => 'title' );
        for ( $i = 0; $i < 4; $i++ )
            $nested = array( 'type' => 'two_columns', 'placeholders' => array( 'left' => array( $nested ) ) );
        $this->assertContains( 'too_deep', self::codes( self::validate( SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array( $nested ) ) ) ) ) ) );

        $blocks = array_fill( 0, 6, array( 'type' => 'title' ) );
        $result = self::validate( SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => $blocks ) ) ), array(), array( 'max_blocks' => 5 ) );
        $this->assertSame( array( 'too_many_blocks' ), self::codes( $result ) );
    }

    public function testParameterValues(): void
    {
        $title = function ( array $parameters ) {
            return SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array( array( 'type' => 'title', 'parameters' => $parameters ) ) ) ) );
        };
        $this->assertSame( array( 'unknown_parameter' ), self::codes( self::validate( $title( array( 'subtitle' => 'x' ) ) ) ) );
        $this->assertSame( array( 'invalid_parameter_value' ), self::codes( self::validate( $title( array( 'level' => 9 ) ) ) ), 'above max' );
        $this->assertSame( array( 'invalid_parameter_value' ), self::codes( self::validate( $title( array( 'level' => 0 ) ) ) ), 'below min' );
        $this->assertSame( array( 'invalid_parameter_value' ), self::codes( self::validate( $title( array( 'level' => 'two' ) ) ) ) );
        $this->assertSame( array( 'invalid_parameter_value' ), self::codes( self::validate( $title( array( 'use_link' => 'maybe' ) ) ) ) );
        $this->assertSame( array( 'invalid_parameter_value' ), self::codes( self::validate( $title( array( 'set_container:size' => 'huge' ) ) ) ) );
        $this->assertSame( array( 'invalid_parameter_value' ), self::codes( self::validate( $title( array( 'title' => array( 'x' ) ) ) ) ) );
        $this->assertSame( array( 'markup_not_allowed' ), self::codes( self::validate( $title( array( 'title' => 'Hi <script>alert(1)</script>' ) ) ) ) );
        $this->assertSame( array( 'markup_not_allowed' ), self::codes( self::validate( $title( array( 'css_class' => '"><img src=x onerror=1>' ) ) ) ) );
        $this->assertSame( array( 'parameter_too_long' ), self::codes( self::validate( $title( array( 'title' => str_repeat( 'a', 70000 ) ) ) ) ) );

        $ok = self::validate( $title( array( 'title' => 'Tom & Jerry < 3', 'use_link' => false, 'set_container:size' => 'wide', 'level' => '4' ) ) );
        $this->assertTrue( $ok['ok'], 'an ampersand and a lone "<" are text' );
        $this->assertSame( array( 'level' => '4', 'set_container:size' => 'wide', 'title' => 'Tom & Jerry < 3', 'use_link' => '0' ), $ok['spec']['zones']['main']['blocks'][0]['parameters'] );
    }

    public function testLinks(): void
    {
        $title = function ( array $parameters ) {
            return SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array( array( 'type' => 'title', 'parameters' => $parameters ) ) ) ) );
        };
        foreach ( array( 'javascript:alert(1)', 'JavaScript:alert(1)', 'data:text/html,x', 'vbscript:x', '//evil.example/x', 'https://', 'ftp://x.example' ) as $bad )
            $this->assertSame( array( 'unsafe_url' ), self::codes( self::validate( $title( array( 'link' => $bad ) ) ) ), $bad );
        foreach ( array( 'https://example.com/a?b=c#d', 'http://example.com', '/about', 'about/team', '#top', 'mailto:a@example.com', 'tel:+15551234' ) as $good )
            $this->assertTrue( self::validate( $title( array( 'link' => $good ) ) )['ok'], $good );
        // an e-mail link holds the address alone
        $this->assertTrue( self::validate( $title( array( 'link' => 'info@example.com', 'link:link_type' => 'email' ) ) )['ok'] );
    }

    public function testRichTextIsCleanedAndRawHtmlRefused(): void
    {
        $rich = SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array( array( 'type' => 'rich_text', 'parameters' => array(
            'content' => '<p onclick="x()">Hi <a href="javascript:alert(1)">there</a><script>alert(1)</script><img src=x onerror=alert(1)></p>' ) ) ) ) ) );
        $result = self::validate( $rich );
        $this->assertTrue( $result['ok'] );
        $this->assertSame( 'rich_text_cleaned', $result['warnings'][0]['code'] );
        $clean = $result['spec']['zones']['main']['blocks'][0]['parameters']['content'];
        $this->assertStringNotContainsString( 'script', $clean );
        $this->assertStringNotContainsString( 'onclick', $clean );
        $this->assertStringNotContainsString( 'javascript', $clean );
        $this->assertStringNotContainsString( '<img', $clean );
        $this->assertStringContainsString( '<a>there</a>', $clean );

        $html = SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array( array( 'type' => 'html', 'parameters' => array( 'content' => '<div>x</div>' ) ) ) ) ) );
        $this->assertSame( array( 'raw_html_not_allowed' ), self::codes( self::validate( $html ) ) );
        $this->assertTrue( self::validate( $html, array(), array( 'allow_raw_html' => true ) )['ok'], 'AllowRawHtml=enabled' );
        // a value the layout holds already passes as it is
        $existing = expLayoutsCoreSpecFormat::existing( $html );
        $this->assertTrue( self::validate( SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array(
            array( 'type' => 'html', 'name' => 'renamed', 'parameters' => array( 'content' => '<div>x</div>' ) ) ) ) ) ), array( 'existing' => $existing ) )['ok'] );
    }

    public function testExistingBlocksPassAsTheyAre(): void
    {
        // a block of a type no longer offered, with a stored parameter its definition no longer has
        $stored = array( 'type' => 'old_banner', 'view_type' => 'wide', 'legacy_parameters' => array( 'markup' => '<b>old</b>' ) );
        $spec = SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array( $stored, array( 'type' => 'title' ) ) ) ) );
        $existing = expLayoutsCoreSpecFormat::existing( $spec );
        $result = self::validate( $spec, array( 'existing' => $existing ) );
        $this->assertTrue( $result['ok'], json_encode( $result['errors'] ) );
        $this->assertSame( $stored, $result['spec']['zones']['main']['blocks'][0] );
        // changed, it is checked like any block
        $changed = $stored;
        $changed['name'] = 'x';
        $this->assertSame( array( 'unknown_block_type' ), self::codes( self::validate( SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array( $changed ) ) ) ), array( 'existing' => $existing ) ) ) );
    }

    public function testLegacyParameters(): void
    {
        $block = function ( array $legacy ) {
            return SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array( array( 'type' => 'title', 'legacy_parameters' => $legacy ) ) ) ) );
        };
        $this->assertSame( array( 'not_legacy' ), self::codes( self::validate( $block( array( 'title' => 'x' ) ) ) ) );
        $this->assertSame( array( 'markup_not_allowed' ), self::codes( self::validate( $block( array( 'old' => '<i>x</i>' ) ) ) ) );
        $this->assertSame( array( 'invalid_parameter_value' ), self::codes( self::validate( $block( array( 'old' => 5 ) ) ) ) );
        $this->assertTrue( self::validate( $block( array( 'old' => 'plain' ) ) )['ok'] );
    }

    public function testCollections(): void
    {
        $list = function ( $collection ) {
            return SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array( array( 'type' => 'list', 'collection' => $collection ) ) ) ) );
        };
        $this->assertSame( array( 'unknown_collection_type' ), self::codes( self::validate( $list( array( 'type' => 'smart' ) ) ) ) );
        $this->assertSame( array( 'invalid_collection_value' ), self::codes( self::validate( $list( array( 'type' => 'manual', 'limit' => 500 ) ) ) ) );
        $this->assertSame( array( 'invalid_collection_value' ), self::codes( self::validate( $list( array( 'type' => 'manual', 'offset' => -1 ) ) ) ) );
        $this->assertSame( array( 'node_not_found' ), self::codes( self::validate( $list( array( 'type' => 'manual', 'items' => array( array( 'node' => 999 ) ) ) ) ) ) );
        $this->assertSame( array( 'object_not_found' ), self::codes( self::validate( $list( array( 'type' => 'manual', 'items' => array( array( 'object' => 8 ) ) ) ) ) ) );
        $this->assertSame( array( 'invalid_type' ), self::codes( self::validate( $list( array( 'type' => 'manual', 'items' => array( array( 'node' => 42, 'object' => 7 ) ) ) ) ) ) );
        $this->assertSame( array( 'invalid_type' ), self::codes( self::validate( $list( array( 'type' => 'manual', 'items' => array( array( 'node' => '42' ) ) ) ) ) ) );
        $this->assertSame( array( 'too_many_items' ), self::codes( self::validate( $list( array( 'type' => 'manual', 'items' => array_fill( 0, 4, array( 'node' => 42 ) ) ) ), array(), array( 'max_collection_items' => 3 ) ) ) );
        $this->assertSame( array( 'query_on_manual' ), self::codes( self::validate( $list( array( 'type' => 'manual', 'query' => array( 'type' => 'contents' ) ) ) ) ) );
        $this->assertSame( array( 'query_missing' ), self::codes( self::validate( $list( array( 'type' => 'dynamic' ) ) ) ) );
        $this->assertSame( array( 'unknown_query_type' ), self::codes( self::validate( $list( array( 'type' => 'dynamic', 'query' => array( 'type' => 'magic' ) ) ) ) ) );
        $this->assertSame( array( 'unknown_query_parameter' ), self::codes( self::validate( $list( array( 'type' => 'dynamic', 'query' => array( 'type' => 'contents', 'parameters' => array( 'sql' => '1' ) ) ) ) ) ) );
        $this->assertSame( array( 'node_not_found' ), self::codes( self::validate( $list( array( 'type' => 'dynamic', 'query' => array( 'type' => 'contents', 'parameters' => array( 'parent_location_id' => 5 ) ) ) ) ) ) );
        $this->assertSame( array( 'invalid_parameter_value' ), self::codes( self::validate( $list( array( 'type' => 'dynamic', 'query' => array( 'type' => 'contents', 'parameters' => array( 'content_types' => array( 'user' ) ) ) ) ) ) ) );

        // a collection on a block that shows none is kept with a warning
        $result = self::validate( SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array( array( 'type' => 'title', 'collection' => array( 'type' => 'manual' ) ) ) ) ) ) );
        $this->assertTrue( $result['ok'] );
        $this->assertSame( 'collection_unused', $result['warnings'][0]['code'] );
        $this->assertSame( array( 'invalid_type' ), self::codes( self::validate( SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array(
            array( 'type' => 'list', 'collection' => array( 'type' => 'manual' ), 'collections' => array() ) ) ) ) ) ) ) );
    }

    public function testBrowseReferences(): void
    {
        $image = function ( $value ) {
            return SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array( array( 'type' => 'image', 'parameters' => array( 'image' => $value ) ) ) ) ) );
        };
        $this->assertTrue( self::validate( $image( 43 ) )['ok'] );
        $this->assertTrue( self::validate( $image( '' ) )['ok'], 'empty is no image' );
        $this->assertSame( array( 'node_not_found' ), self::codes( self::validate( $image( 44 ) ) ) );
        $this->assertSame( array( 'invalid_parameter_value' ), self::codes( self::validate( $image( 'x1' ) ) ) );
        $this->assertSame( array( 'invalid_parameter_value' ), self::codes( self::validate( $image( -3 ) ) ) );
    }

    public function testErrorPathsAreJsonPointers(): void
    {
        $result = self::validate( SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array(
            array( 'type' => 'title' ),
            array( 'type' => 'two_columns', 'placeholders' => array( 'right' => array( array( 'type' => 'title', 'parameters' => array( 'level' => 99 ) ) ) ) ),
        ) ) ) ) );
        $this->assertSame( '/zones/main/blocks/1/placeholders/right/0/parameters/level', $result['errors'][0]['path'] );
        $this->assertNull( $result['spec'], 'no spec after an error' );
    }

    public function testDisplaySettings(): void
    {
        $with = function ( $display, array $item = array() ) {
            return self::validate( SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array(
                array( 'type' => 'list', 'display' => $display, 'collection' => array( 'type' => 'manual', 'items' => array( array( 'node' => 42 ) + $item ) ) ) ) ) ) ) );
        };
        $display = array( 'config' => array( 'visibility' => array( 'visibility_status' => 'hidden' ) ), 'always_available' => false );
        $result = $with( $display, array( 'view_type' => 'overlay' ) );
        $this->assertTrue( $result['ok'], json_encode( $result['errors'] ) );
        $block = $result['spec']['zones']['main']['blocks'][0];
        $this->assertSame( $display, $block['display'] );
        $this->assertSame( array( array( 'node' => 42, 'view_type' => 'overlay' ) ), $block['collection']['items'] );
        $this->assertSame( array( 'invalid_type' ), self::codes( $with( 'hidden' ) ) );
        $this->assertSame( array( 'invalid_type' ), self::codes( $with( array( 'translatable' => 'no' ) ) ) );
        $this->assertSame( array( 'unknown_property' ), self::codes( $with( array( 'hidden' => true ) ) ) );
        $this->assertSame( array( 'invalid_type' ), self::codes( $with( array( 'config' => array( 'a' => 1 ) ), array( 'config' => 'x' ) ) ) );
    }
}
