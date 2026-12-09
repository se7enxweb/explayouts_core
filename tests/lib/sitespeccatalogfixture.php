<?php
/**
 * A site spec catalog as expLayoutsCoreSiteSpecService::catalog() makes it, for the tests that need no installation:
 * the content classes folder, article, landing_page, event (with an unsupported image field) and user, and the
 * layout catalog of SpecCatalogFixture.
 *
 * @license GPL-2.0-or-later
 */
class SiteSpecCatalogFixture
{
    public static function field( $datatype, $required = false, array $extra = array() )
    {
        return $extra + array( 'datatype' => $datatype, 'required' => $required, 'max_length' => 0, 'min' => null, 'max' => null, 'options' => array(), 'multiple' => false );
    }

    public static function catalog( array $limits = array() )
    {
        return array(
            'classes' => array(
                'folder' => array( 'identifier' => 'folder', 'name' => 'Folder', 'is_container' => true, 'fields' => array(
                    'name' => self::field( 'ezstring', true, array( 'max_length' => 50 ) ),
                    'short_description' => self::field( 'ezxmltext' ),
                    'show_children' => self::field( 'ezboolean' ),
                ) ),
                'article' => array( 'identifier' => 'article', 'name' => 'Article', 'is_container' => false, 'fields' => array(
                    'title' => self::field( 'ezstring', true ),
                    'intro' => self::field( 'ezxmltext' ),
                    'body' => self::field( 'ezxmltext' ),
                    'summary' => self::field( 'eztext' ),
                    'rating' => self::field( 'ezinteger', false, array( 'min' => 1, 'max' => 5 ) ),
                    'price' => self::field( 'ezfloat' ),
                    'contact' => self::field( 'ezemail' ),
                    'website' => self::field( 'ezurl' ),
                    'tags' => self::field( 'ezkeyword' ),
                    'publish_date' => self::field( 'ezdate' ),
                    'starts' => self::field( 'ezdatetime' ),
                    'colour' => self::field( 'ezselection', false, array( 'options' => array( 'Red', 'Green' ) ) ),
                    'colours' => self::field( 'ezselection', false, array( 'options' => array( 'Red', 'Green' ), 'multiple' => true ) ),
                    'image' => self::field( 'ezimage' ),
                ) ),
                'landing_page' => array( 'identifier' => 'landing_page', 'name' => 'Landing page', 'is_container' => true, 'fields' => array(
                    'name' => self::field( 'ezstring', true ),
                ) ),
                'user' => array( 'identifier' => 'user', 'name' => 'User', 'is_container' => false, 'fields' => array(
                    'first_name' => self::field( 'ezstring' ),
                ) ),
            ),
            'denied_classes' => array( 'user', 'user_group' ),
            'layouts' => SpecCatalogFixture::catalog(),
            'limits' => $limits,
        );
    }

    /**
     * A valid site spec: a landing page with an article below a folder, a layout that lists the folder, two rules.
     */
    public static function spec()
    {
        return array(
            'format' => 'exponential-site-spec',
            'version' => 1,
            'site' => array( 'identifier' => 'garden', 'name' => 'Community garden' ),
            'content' => array(
                'parent' => 2,
                'items' => array(
                    array( 'id' => 'home', 'class' => 'landing_page', 'fields' => array( 'name' => 'Welcome' ) ),
                    array( 'id' => 'news', 'class' => 'folder', 'fields' => array( 'name' => 'News', 'short_description' => '<p>What grows</p>' ), 'children' => array(
                        array( 'id' => 'spring', 'class' => 'article', 'fields' => array( 'title' => 'Spring', 'body' => '<p>Beds <strong>open</strong></p>', 'tags' => array( 'beds', 'spring' ) ) ),
                    ) ),
                ),
            ),
            'layouts' => array(
                array(
                    'layout' => array( 'identifier' => 'garden_home', 'name' => 'Garden home', 'type' => 'layout_1' ),
                    'zones' => array( 'main' => array( 'blocks' => array(
                        array( 'type' => 'title', 'parameters' => array( 'title' => 'Welcome' ) ),
                        array( 'type' => 'list', 'collection' => array( 'type' => 'dynamic', 'limit' => 3, 'query' => array( 'type' => 'contents', 'parameters' => array( 'parent_location_id' => '@news' ) ) ) ),
                        array( 'type' => 'list', 'collection' => array( 'type' => 'manual', 'items' => array( array( 'node' => '@spring' ), array( 'object' => '@spring' ), array( 'node' => 42 ) ) ) ),
                    ) ) ),
                ),
            ),
            'rules' => array(
                array( 'layout' => 'garden_home', 'targets' => array( array( 'type' => 'node', 'value' => '@home' ) ), 'priority' => 10 ),
                array( 'layout' => 'garden_home', 'targets' => array( array( 'type' => 'path_prefix', 'value' => '/garden' ) ), 'conditions' => array( array( 'type' => 'siteaccess', 'value' => 'site' ) ), 'enabled' => false ),
            ),
            'settings' => array( 'site_name' => 'Community garden', 'meta_description' => 'Beds, workshops and a plant swap' ),
        );
    }
}
