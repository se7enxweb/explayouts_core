<?php
/**
 * The site spec validator: structure, content items and their fields, references, layouts, rules, settings. No
 * database.
 *
 * @license GPL-2.0-or-later
 */
use PHPUnit\Framework\TestCase;

class SiteSpecValidatorTest extends TestCase
{
    protected static function validate( $spec, array $context = array(), array $limits = array() )
    {
        return expLayoutsCoreSiteSpecValidator::validate( $spec, SiteSpecCatalogFixture::catalog( $limits ), $context + SpecCatalogFixture::context() );
    }

    protected static function codes( array $result )
    {
        return array_map( function ( $error ) { return $error['code']; }, $result['errors'] );
    }

    protected static function withItem( array $item )
    {
        $spec = SiteSpecCatalogFixture::spec();
        $spec['content']['items'][] = $item;
        return $spec;
    }

    public function testTheExampleIsValidAndNormalised(): void
    {
        $result = self::validate( SiteSpecCatalogFixture::spec() );
        $this->assertTrue( $result['ok'], json_encode( $result['errors'] ) );
        $this->assertSame( array( 'items' => 3, 'layouts' => 1, 'rules' => 2, 'settings' => 2 ), $result['counts'] );
        $site = $result['site'];
        $this->assertSame( array( 'identifier' => 'garden', 'name' => 'Community garden' ), $site['site'] );
        $this->assertSame( 2, $site['parent'] );
        $this->assertSame( array( 'home', 'news', 'spring' ), array_column( $site['items'], 'id' ) );
        $this->assertSame( array( null, null, 'news' ), array_column( $site['items'], 'parent' ) );
        $this->assertSame( 'site-spec-garden-spring', $site['items'][2]['remote_id'] );
        $this->assertSame( 'beds, spring', $site['items'][2]['fields']['tags'] );
        $this->assertSame( array( 'news', 'spring' ), $site['layouts'][0]['references'] );
        $this->assertSame( 'exponential-layouts-spec', $site['layouts'][0]['spec']['format'] );
        // the layout keeps its references: they are resolved when the spec is applied
        $this->assertSame( '@news', $site['layouts'][0]['spec']['zones']['main']['blocks'][1]['collection']['query']['parameters']['parent_location_id'] );
        $this->assertTrue( $site['rules'][0]['enabled'] );
        $this->assertFalse( $site['rules'][1]['enabled'] );
        $this->assertSame( array( array( 'type' => 'node', 'value' => '@home' ) ), $site['rules'][0]['targets'] );
        $this->assertNull( $site['rules'][1]['priority'] );
    }

    public function testJsonText(): void
    {
        $this->assertTrue( self::validate( json_encode( SiteSpecCatalogFixture::spec() ) )['ok'] );
        $this->assertSame( array( 'invalid_json' ), self::codes( self::validate( '{"format":' ) ) );
        $this->assertSame( array( 'invalid_spec' ), self::codes( self::validate( '[]' ) ) );
    }

    public function testFormatAndVersion(): void
    {
        $spec = SiteSpecCatalogFixture::spec();
        $spec['format'] = 'exponential-layouts-spec';
        $this->assertSame( array( 'format_unknown' ), self::codes( self::validate( $spec ) ) );
        $spec = SiteSpecCatalogFixture::spec();
        $spec['version'] = 2;
        $this->assertSame( array( 'version_unsupported' ), self::codes( self::validate( $spec ) ) );
        $spec['version'] = '1';
        $this->assertSame( array( 'version_unsupported' ), self::codes( self::validate( $spec ) ) );
    }

    public function testUnknownPropertiesAndSite(): void
    {
        $spec = SiteSpecCatalogFixture::spec();
        $spec['extra'] = 1;
        $spec['site']['identifier'] = 'Bad Name';
        $codes = self::codes( self::validate( $spec ) );
        $this->assertContains( 'unknown_property', $codes );
        $this->assertContains( 'invalid_identifier', $codes );
        $spec = SiteSpecCatalogFixture::spec();
        unset( $spec['site'] );
        $this->assertContains( 'invalid_type', self::codes( self::validate( $spec ) ) );
    }

    public function testItemsNeedUniqueIdsAndKnownClasses(): void
    {
        $this->assertSame( array( 'duplicate_item' ), self::codes( self::validate( self::withItem( array( 'id' => 'home', 'class' => 'folder', 'fields' => array( 'name' => 'x' ) ) ) ) ) );
        $this->assertSame( array( 'unknown_class' ), self::codes( self::validate( self::withItem( array( 'id' => 'x', 'class' => 'nope' ) ) ) ) );
        $this->assertSame( array( 'class_not_allowed' ), self::codes( self::validate( self::withItem( array( 'id' => 'x', 'class' => 'user', 'fields' => array( 'first_name' => 'a' ) ) ) ) ) );
        $this->assertSame( array( 'invalid_identifier' ), self::codes( self::validate( self::withItem( array( 'id' => 'a b', 'class' => 'folder', 'fields' => array( 'name' => 'x' ) ) ) ) ) );
        $this->assertSame( array( 'invalid_identifier' ), self::codes( self::validate( self::withItem( array( 'class' => 'folder', 'fields' => array( 'name' => 'x' ) ) ) ) ) );
        $this->assertSame( array( 'duplicate_item' ), self::codes( self::validate( self::withItem( array( 'id' => 'x', 'remote_id' => 'site-spec-garden-home', 'class' => 'folder', 'fields' => array( 'name' => 'x' ) ) ) ) ) );
    }

    public function testChildrenOnlyInContainers(): void
    {
        $result = self::validate( self::withItem( array( 'id' => 'a', 'class' => 'article', 'fields' => array( 'title' => 'A' ),
            'children' => array( array( 'id' => 'b', 'class' => 'article', 'fields' => array( 'title' => 'B' ) ) ) ) ) );
        $this->assertSame( array( 'not_a_container' ), self::codes( $result ) );
    }

    public function testLimits(): void
    {
        $this->assertContains( 'too_many_items', self::codes( self::validate( SiteSpecCatalogFixture::spec(), array(), array( 'max_items' => 2 ) ) ) );
        $this->assertContains( 'too_deep', self::codes( self::validate( SiteSpecCatalogFixture::spec(), array(), array( 'max_depth' => 1 ) ) ) );
        $this->assertSame( array( 'spec_too_large' ), self::codes( self::validate( SiteSpecCatalogFixture::spec(), array(), array( 'max_spec_bytes' => 100 ) ) ) );
        $this->assertContains( 'too_many_layouts', self::codes( self::validate( SiteSpecCatalogFixture::spec(), array(), array( 'max_layouts' => 0 ) ) ) );
        $this->assertSame( array( 'too_many_rules' ), self::codes( self::validate( SiteSpecCatalogFixture::spec(), array(), array( 'max_rules' => 1 ) ) ) );
    }

    public function testFieldValues(): void
    {
        $good = array( 'title' => 'T', 'summary' => "Two\nlines & more", 'rating' => '4', 'price' => 2.5, 'contact' => 'a@example.org',
                       'website' => array( 'url' => 'https://example.org', 'text' => 'Example' ), 'tags' => 'a, b,a', 'publish_date' => '2026-05-01',
                       'starts' => 1700000000, 'colour' => 'Red', 'colours' => array( 'Red', 'Green' ), 'body' => '<p>x</p>' );
        $result = self::validate( self::withItem( array( 'id' => 'x', 'class' => 'article', 'fields' => $good ) ) );
        $this->assertTrue( $result['ok'], json_encode( $result['errors'] ) );
        $fields = $result['site']['items'][3]['fields'];
        $this->assertSame( '4', $fields['rating'] );
        $this->assertSame( '2.5', $fields['price'] );
        $this->assertSame( 'https://example.org|Example', $fields['website'] );
        $this->assertSame( 'a, b', $fields['tags'] );
        $this->assertSame( (string)strtotime( '2026-05-01' ), $fields['publish_date'] );
        $this->assertSame( '1700000000', $fields['starts'] );
        $this->assertSame( 'Red|Green', $fields['colours'] );

        // the stored forms that exp:layouts:spec export writes are read back as they are
        $stored = array( 'title' => 'T', 'website' => 'https://example.org|Example', 'publish_date' => '1777593600', 'colours' => 'Red|Green', 'colour' => '', 'body' => '<p>x</p>' );
        $result = self::validate( self::withItem( array( 'id' => 'x', 'class' => 'article', 'fields' => $stored ) ) );
        $this->assertTrue( $result['ok'], json_encode( $result['errors'] ) );
        $fields = $result['site']['items'][3]['fields'];
        $this->assertSame( 'https://example.org|Example', $fields['website'] );
        $this->assertSame( '1777593600', $fields['publish_date'] );
        $this->assertSame( 'Red|Green', $fields['colours'] );
        $this->assertSame( '', $fields['colour'] );
        $this->assertSame( '<p>x</p>', $fields['body'] );

        $cases = array(
            array( array( 'title' => '<b>T</b>' ), 'markup_not_allowed' ),
            array( array( 'title' => '' ), 'required_field_missing' ),
            array( array( 'title' => str_repeat( 'x', 256 ) ), 'value_too_long' ),
            array( array( 'title' => 'T', 'rating' => 9 ), 'invalid_field_value' ),
            array( array( 'title' => 'T', 'rating' => 'many' ), 'invalid_field_value' ),
            array( array( 'title' => 'T', 'price' => 'cheap' ), 'invalid_field_value' ),
            array( array( 'title' => 'T', 'contact' => 'nobody' ), 'invalid_field_value' ),
            array( array( 'title' => 'T', 'website' => 'javascript:alert(1)' ), 'unsafe_url' ),
            array( array( 'title' => 'T', 'publish_date' => '2026-02-30' ), 'invalid_field_value' ),
            array( array( 'title' => 'T', 'colour' => 'Blue' ), 'invalid_field_value' ),
            array( array( 'title' => 'T', 'colour' => array( 'Red', 'Green' ) ), 'invalid_field_value' ),
            array( array( 'title' => 'T', 'image' => 'x.png' ), 'unsupported_datatype' ),
            array( array( 'title' => 'T', 'nope' => 'x' ), 'unknown_field' ),
            array( array( 'title' => 'T', 'body' => array( 'p' ) ), 'invalid_type' ),
            array( array( 'title' => "T\x01" ), 'markup_not_allowed' ),
            array( array( 'rating' => 3 ), 'required_field_missing' ),
        );
        foreach ( $cases as $case )
            $this->assertSame( array( $case[1] ), self::codes( self::validate( self::withItem( array( 'id' => 'x', 'class' => 'article', 'fields' => $case[0] ) ) ) ), json_encode( $case[0] ) );
    }

    public function testRichTextIsCleanedWithAWarning(): void
    {
        $result = self::validate( self::withItem( array( 'id' => 'x', 'class' => 'article', 'fields' => array( 'title' => 'T', 'body' => '<p>a<script>b()</script></p>' ) ) ) );
        $this->assertTrue( $result['ok'] );
        $this->assertContains( 'rich_text_cleaned', array_column( $result['warnings'], 'code' ) );
        $this->assertSame( '/content/items/2/fields/body', $result['warnings'][0]['path'] );
    }

    public function testReferencesInLayouts(): void
    {
        $spec = SiteSpecCatalogFixture::spec();
        $spec['layouts'][0]['zones']['main']['blocks'][1]['collection']['query']['parameters']['parent_location_id'] = '@nowhere';
        $result = self::validate( $spec );
        $this->assertSame( array( 'unknown_reference' ), self::codes( $result ) );
        $this->assertSame( '/layouts/0/zones/main/blocks/1/collection/query/parameters/parent_location_id', $result['errors'][0]['path'] );

        // a node id that does not exist is the layout validator's error, with the path into the site spec
        $spec = SiteSpecCatalogFixture::spec();
        $spec['layouts'][0]['zones']['main']['blocks'][2]['collection']['items'][2]['node'] = 999;
        $result = self::validate( $spec );
        $this->assertSame( array( 'node_not_found' ), self::codes( $result ) );
        $this->assertSame( '/layouts/0/zones/main/blocks/2/collection/items/2', $result['errors'][0]['path'] );

        // a reference where no node is taken is text, and the layout validator judges it
        $spec = SiteSpecCatalogFixture::spec();
        $spec['layouts'][0]['zones']['main']['blocks'][0]['parameters']['title'] = '@home';
        $this->assertTrue( self::validate( $spec )['ok'] );
    }

    public function testLayoutErrorsComeFromTheLayoutValidator(): void
    {
        $spec = SiteSpecCatalogFixture::spec();
        $spec['layouts'][0]['zones']['main']['blocks'][0]['type'] = 'nope';
        $result = self::validate( $spec );
        $this->assertSame( array( 'unknown_block_type' ), self::codes( $result ) );
        $this->assertSame( '/layouts/0/zones/main/blocks/0/type', $result['errors'][0]['path'] );

        $spec = SiteSpecCatalogFixture::spec();
        $spec['layouts'][] = $spec['layouts'][0];
        $this->assertSame( array( 'duplicate_layout' ), self::codes( self::validate( $spec ) ) );

        $spec = SiteSpecCatalogFixture::spec();
        unset( $spec['layouts'][0]['layout']['identifier'] );
        $this->assertContains( 'invalid_identifier', self::codes( self::validate( $spec ) ) );

        $spec = SiteSpecCatalogFixture::spec();
        $spec['layouts'][0]['layout']['type'] = 'admin_1';
        $this->assertSame( array( 'group_not_allowed' ), self::codes( self::validate( $spec ) ) );
    }

    public function testACustomLayoutValidatorIsUsed(): void
    {
        $seen = array();
        $result = self::validate( SiteSpecCatalogFixture::spec(), array( 'layout_validate' => function ( $spec, $nodeExists, $objectExists ) use ( &$seen ) {
            $seen[] = $spec['zones']['main']['blocks'][1]['collection']['query']['parameters']['parent_location_id'];
            $this->assertTrue( $nodeExists( expLayoutsCoreSiteSpecValidator::PLACEHOLDER_NODE + 1 ) );
            $this->assertFalse( $nodeExists( 999 ) );
            $this->assertTrue( $objectExists( 7 ) );
            return array( 'ok' => true, 'errors' => array(), 'warnings' => array(), 'spec' => $spec );
        } ) );
        $this->assertTrue( $result['ok'] );
        $this->assertSame( array( expLayoutsCoreSiteSpecValidator::PLACEHOLDER_NODE + 1 ), $seen );
    }

    public function testRules(): void
    {
        $cases = array(
            array( array( 'layout' => 'nope', 'targets' => array( array( 'type' => 'node', 'value' => '2' ) ) ), 'unknown_layout' ),
            array( array( 'layout' => 'garden_home', 'targets' => array() ), 'rule_without_target' ),
            array( array( 'layout' => 'garden_home', 'targets' => array( array( 'type' => 'bogus', 'value' => 'x' ) ) ), 'unknown_rule_type' ),
            array( array( 'layout' => 'garden_home', 'targets' => array( array( 'type' => 'node', 'value' => '@nobody' ) ) ), 'unknown_reference' ),
            array( array( 'layout' => 'garden_home', 'targets' => array( array( 'type' => 'node', 'value' => 'abc' ) ) ), 'invalid_parameter_value' ),
            array( array( 'layout' => 'garden_home', 'targets' => array( array( 'type' => 'node', 'value' => 999 ) ) ), 'node_not_found' ),
            array( array( 'layout' => 'garden_home', 'targets' => array( array( 'type' => 'path_prefix', 'value' => '<script>' ) ) ), 'invalid_parameter_value' ),
            array( array( 'layout' => 'garden_home', 'targets' => array( array( 'type' => 'node', 'value' => '@news' ) ), 'enabled' => 'yes' ), 'invalid_type' ),
            array( array( 'layout' => 'garden_home', 'targets' => array( array( 'type' => 'node', 'value' => 42 ) ), 'priority' => 1.5 ), 'invalid_type' ),
            array( array( 'layout' => 'garden_home', 'targets' => array( array( 'type' => 'node', 'value' => '@home' ) ) ), 'duplicate_rule' ),
        );
        foreach ( $cases as $case )
        {
            $spec = SiteSpecCatalogFixture::spec();
            $spec['rules'][] = $case[0];
            $this->assertSame( array( $case[1] ), self::codes( self::validate( $spec ) ), json_encode( $case[0] ) );
        }
        // a layout of the site that the spec does not hold
        $spec = SiteSpecCatalogFixture::spec();
        $spec['rules'][] = array( 'layout' => 'on_site', 'targets' => array( array( 'type' => 'node', 'value' => 42 ) ) );
        $this->assertTrue( self::validate( $spec, array( 'layout_exists' => function ( $identifier ) { return $identifier === 'on_site'; } ) )['ok'] );
    }

    public function testSettings(): void
    {
        $spec = SiteSpecCatalogFixture::spec();
        $spec['settings']['IndexPage'] = '/x';
        $this->assertSame( array( 'unknown_setting' ), self::codes( self::validate( $spec ) ) );
        $spec = SiteSpecCatalogFixture::spec();
        $spec['settings']['site_name'] = "Name\n[SiteAccessSettings]";
        $this->assertSame( array( 'markup_not_allowed' ), self::codes( self::validate( $spec ) ) );
    }

    public function testContentParent(): void
    {
        $spec = SiteSpecCatalogFixture::spec();
        $spec['content']['parent'] = array( 'remote_id' => 'abc123' );
        $this->assertSame( array( 'remote_id' => 'abc123' ), self::validate( $spec )['site']['parent'] );
        $spec['content']['parent'] = 999;
        $this->assertSame( array( 'node_not_found' ), self::codes( self::validate( $spec ) ) );
        $spec['content']['parent'] = 'top';
        $this->assertSame( array( 'invalid_type' ), self::codes( self::validate( $spec ) ) );
    }

    public function testAnEmptySiteIsValid(): void
    {
        $result = self::validate( array( 'format' => 'exponential-site-spec', 'version' => 1, 'site' => array( 'identifier' => 'x' ) ) );
        $this->assertTrue( $result['ok'] );
        $this->assertSame( array( 'items' => 0, 'layouts' => 0, 'rules' => 0, 'settings' => 0 ), $result['counts'] );
    }

    public function testRuleKeyIgnoresTargetOrder(): void
    {
        $a = array( 'layout' => 'l', 'targets' => array( array( 'type' => 'node', 'value' => '2' ), array( 'type' => 'subtree', 'value' => '5' ) ) );
        $b = array( 'layout' => 'l', 'targets' => array_reverse( $a['targets'] ) );
        $this->assertSame( expLayoutsCoreSiteSpecValidator::ruleKey( $a ), expLayoutsCoreSiteSpecValidator::ruleKey( $b ) );
    }


    public function testExistingContent(): void
    {
        // content the site holds: required fields may be left out, references use the real ids
        $existing = function ( $remoteId ) {
            if ( $remoteId === 'site-spec-garden-spring' )
                return array( 'node_id' => 42, 'object_id' => 7 );
            if ( $remoteId === 'site-spec-garden-news' )
                return array( 'node_id' => null, 'object_id' => 8 );
            return null;
        };
        $spec = SiteSpecCatalogFixture::spec();
        $spec['content']['items'][1]['children'][0]['fields'] = array( 'summary' => 'Only this' );
        $seen = array();
        $result = self::validate( $spec, array( 'existing_item' => $existing, 'layout_validate' => function ( $layout ) use ( &$seen ) {
            $seen = $layout['zones']['main']['blocks'][2]['collection']['items'];
            return array( 'ok' => true, 'errors' => array(), 'warnings' => array(), 'spec' => $layout );
        } ) );
        $this->assertTrue( $result['ok'], json_encode( $result['errors'] ) );
        $this->assertSame( array( array( 'node' => 42 ), array( 'object' => 7 ), array( 'node' => 42 ) ), $seen );
        // a new item still needs its required fields
        $spec['content']['items'][1]['children'][0]['remote_id'] = 'something-new';
        $this->assertSame( array( 'required_field_missing' ), self::codes( self::validate( $spec, array( 'existing_item' => $existing ) ) ) );
    }

    public function testEmptyValuesAreNoValue(): void
    {
        $fields = array( 'title' => 'T', 'rating' => '', 'price' => '', 'publish_date' => '', 'starts' => '', 'website' => '', 'contact' => '', 'tags' => '', 'colour' => '', 'body' => '' );
        $result = self::validate( self::withItem( array( 'id' => 'x', 'class' => 'article', 'fields' => $fields ) ) );
        $this->assertTrue( $result['ok'], json_encode( $result['errors'] ) );
        $this->assertSame( '', $result['site']['items'][3]['fields']['publish_date'] );
    }

}
