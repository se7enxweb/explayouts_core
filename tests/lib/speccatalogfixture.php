<?php
/**
 * A catalog as expLayoutsCoreSpecCatalog::build() makes it, for the tests that need no installation: three layout
 * types (site, mail, admin), the blocks title, rich_text, html, button, list (with a collection), two_columns (a
 * container) and a mail-only block, one query type and two shared layouts.
 *
 * @license GPL-2.0-or-later
 */
class SpecCatalogFixture
{
    public static function parameter( $block, $name, array $definition, $format = null, $reference = null, $group = 'design' )
    {
        if ( $format === null )
        {
            $type = isset( $definition['type'] ) ? $definition['type'] : 'string';
            $format = in_array( $type, array( 'string', 'text', 'textarea' ), true ) ? 'plain' : 'none';
        }
        return array(
            'definition' => $definition,
            'format' => $format,
            'group' => $group,
            'hidden' => false,
            'reference' => $reference,
            'schema' => expLayoutsCoreSpecSchema::parameterSchema( $definition, array( 'x-format' => $format, 'x-group' => $group ), 1000 ),
        );
    }

    public static function design( $block )
    {
        return array(
            'css_class' => self::parameter( $block, 'css_class', array( 'name' => 'CSS class', 'type' => 'string', 'default' => '' ) ),
            'set_container' => self::parameter( $block, 'set_container', array( 'name' => 'Wrap in container', 'type' => 'compound_checkbox', 'default' => '1' ) ),
            'set_container:size' => self::parameter( $block, 'set_container:size', array( 'name' => 'Container size', 'type' => 'select', 'default' => '',
                'options' => array( '' => 'Regular', 'narrow' => 'Narrow', 'wide' => 'Wide' ), 'x-parent' => 'set_container' ) ),
        );
    }

    public static function block( $identifier, array $parameters, array $extra = array() )
    {
        $block = $extra + array(
            'identifier' => $identifier,
            'name' => ucfirst( str_replace( '_', ' ', $identifier ) ),
            'category' => 'basic',
            'groups' => array( 'site', 'admin' ),
            'view_types' => array( 'default' ),
            'mail_view_types' => array(),
            'view_type_names' => array(),
            'item_view_types' => array(),
            'placeholders' => array(),
            'is_container' => false,
            'has_collection' => false,
            'content_parameters' => array(),
        );
        $block['parameters'] = $parameters + self::design( $identifier );
        ksort( $block['parameters'] );
        $block['schema'] = expLayoutsCoreSpecSchema::blockSchema( $block );
        return $block;
    }

    public static function catalog( array $limits = array() )
    {
        $blocks = array(
            'title' => self::block( 'title', array(
                'title' => self::parameter( 'title', 'title', array( 'name' => 'Title', 'type' => 'string', 'default' => '' ), null, null, 'content' ),
                'level' => self::parameter( 'title', 'level', array( 'name' => 'Level', 'type' => 'integer', 'default' => 2, 'min' => 1, 'max' => 6 ) ),
                'use_link' => self::parameter( 'title', 'use_link', array( 'name' => 'Use link', 'type' => 'compound_checkbox', 'default' => '0' ) ),
                'link' => self::parameter( 'title', 'link', array( 'name' => 'Link', 'type' => 'string', 'default' => '', 'x-parent' => 'use_link' ), 'url' ),
                'link:link_type' => self::parameter( 'title', 'link:link_type', array( 'name' => 'Link type', 'type' => 'select', 'default' => '',
                    'options' => array( '' => 'No link', 'url' => 'URL', 'internal' => 'Relative URL', 'email' => 'E-mail', 'phone' => 'Phone' ), 'x-parent' => 'use_link' ) ),
            ), array( 'mail_view_types' => array( 'mail_default' ), 'groups' => array( 'site', 'mail', 'admin' ) ) ),
            'rich_text' => self::block( 'rich_text', array(
                'content' => self::parameter( 'rich_text', 'content', array( 'name' => 'Content', 'type' => 'textarea', 'default' => '' ), 'rich-html', null, 'content' ),
            ) ),
            'html' => self::block( 'html', array(
                'content' => self::parameter( 'html', 'content', array( 'name' => 'Raw HTML', 'type' => 'textarea', 'default' => '' ), 'raw-html', null, 'content' ),
            ) ),
            'image' => self::block( 'image', array(
                'image' => self::parameter( 'image', 'image', array( 'name' => 'Image', 'type' => 'browse', 'default' => '' ), 'none', 'node', 'content' ),
            ) ),
            'list' => self::block( 'list', array(
                'columns' => self::parameter( 'list', 'columns', array( 'name' => 'Columns', 'type' => 'select', 'default' => '3', 'options' => array( '2' => '2', '3' => '3', '4' => '4' ) ) ),
            ), array( 'view_types' => array( 'list', 'grid' ), 'item_view_types' => array( 'standard' => 'Standard', 'card' => 'Card' ), 'has_collection' => true, 'category' => 'listing' ) ),
            'two_columns' => self::block( 'two_columns', array(), array( 'view_types' => array( 'two_columns_50_50', 'two_columns_33_66' ),
                'is_container' => true, 'placeholders' => array( 'left', 'right' ), 'category' => 'containers' ) ),
            'mail_footer' => self::block( 'mail_footer', array(
                'text' => self::parameter( 'mail_footer', 'text', array( 'name' => 'Text', 'type' => 'text', 'default' => '' ) ),
            ), array( 'groups' => array( 'mail' ) ) ),
        );

        $queryParameters = array(
            'parent_location_id' => self::parameter( 'query', 'parent_location_id', array( 'name' => 'Parent', 'type' => 'browse', 'default' => '2' ), 'none', 'node', 'query' ),
            'limit' => self::parameter( 'query', 'limit', array( 'name' => 'Limit', 'type' => 'integer', 'default' => 10 ), null, null, 'query' ),
            'content_types' => self::parameter( 'query', 'content_types', array( 'name' => 'Content types', 'type' => 'multiselect', 'default' => array(),
                'options' => array( 'article' => 'Article', 'folder' => 'Folder' ) ), 'none', null, 'query' ),
            'only_main' => self::parameter( 'query', 'only_main', array( 'name' => 'Only main locations', 'type' => 'checkbox', 'default' => '1' ), null, null, 'query' ),
        );

        return array(
            'layout_types' => array(
                'layout_1' => array( 'identifier' => 'layout_1', 'name' => 'Single zone', 'group' => 'site', 'zones' => array( 'main' ) ),
                'layout_2' => array( 'identifier' => 'layout_2', 'name' => 'Header / Main / Footer', 'group' => 'site', 'zones' => array( 'header', 'main', 'footer' ) ),
                'mail_1' => array( 'identifier' => 'mail_1', 'name' => 'Mail', 'group' => 'mail', 'zones' => array( 'body', 'footer' ) ),
                'admin_1' => array( 'identifier' => 'admin_1', 'name' => 'Admin', 'group' => 'admin', 'zones' => array( 'top', 'main' ) ),
            ),
            'blocks' => $blocks,
            'queries' => array(
                'contents' => array( 'identifier' => 'contents', 'name' => 'Contents', 'parameters' => $queryParameters ),
            ),
            'shared_layouts' => array(
                'header_footer' => array( 'id' => 2, 'identifier' => 'header_footer', 'name' => 'Header / Footer', 'group' => 'site', 'zones' => array( 'header', 'footer' ) ),
                'mail_frame' => array( 'id' => 9, 'identifier' => 'mail_frame', 'name' => 'Mail frame', 'group' => 'mail', 'zones' => array( 'footer' ) ),
            ),
            'rule_target_types' => array( 'node', 'subtree', 'path_prefix' ),
            'rule_condition_types' => array( 'siteaccess' ),
            'allowed_groups' => array( 'site', 'mail' ),
            'limits' => $limits + expLayoutsCoreSpecValidator::$defaultLimits,
        );
    }

    /**
     * Nodes 2, 42 and 43 exist, object 7 exists.
     */
    public static function context( array $extra = array() )
    {
        return $extra + array(
            'node_exists' => function ( $id ) { return in_array( (int)$id, array( 2, 42, 43 ), true ); },
            'object_exists' => function ( $id ) { return (int)$id === 7; },
        );
    }

    public static function spec( array $zones, array $layout = array( 'identifier' => 'spring', 'name' => 'Spring', 'type' => 'layout_2' ) )
    {
        return array( 'format' => 'exponential-layouts-spec', 'version' => 1, 'layout' => $layout, 'zones' => $zones );
    }
}
