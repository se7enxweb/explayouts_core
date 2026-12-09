<?php
/**
 * The site spec format: one JSON document that describes a site — a content tree of existing content classes, the
 * layouts of the site (each a layout spec, expLayoutsCoreSpecFormat), the rules that map layouts to pages, and a few
 * site settings. Written by hand, exported from a site (exp:layouts:spec export) or by an assistant; applied by
 * expLayoutsCoreSiteSpecService the same way in every case.
 *
 * - format "exponential-site-spec", version 1; JSON Schema share/spec/site-spec-1.schema.json; doc/SITE_SPEC.md.
 * - Content items name each other with "@<item id>" where a node or an object is expected (block parameters that
 *   take a node, collection items, query parameters, rule targets node and subtree).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsCoreSiteSpecFormat
{
    const FORMAT = 'exponential-site-spec';
    const VERSION = 1;

    /** site.identifier: lower case, used in the remote ids of the content the spec makes. */
    const SITE_PATTERN = '/^[a-z0-9][a-z0-9_\-]{0,39}$/';

    /** The id of a content item within the spec. */
    const ITEM_PATTERN = '/^[A-Za-z0-9_][A-Za-z0-9_\-]{0,49}$/';

    /** A remote id given in the spec. */
    const REMOTE_ID_PATTERN = '/^[A-Za-z0-9_.:\-]{1,100}$/';

    /** A reference to a content item: "@<item id>". */
    const REFERENCE_PATTERN = '/^@([A-Za-z0-9_][A-Za-z0-9_\-]{0,49})$/';

    /**
     * The remote id of an item that does not give one: stable for the site and the item, so applying the spec again
     * finds the content it made.
     */
    public static function defaultRemoteId( $site, $item )
    {
        return 'site-spec-' . $site . '-' . $item;
    }

    /**
     * The item id of a reference ("@about" => "about"), null when the value is no reference.
     */
    public static function reference( $value )
    {
        if ( !is_string( $value ) || !preg_match( self::REFERENCE_PATTERN, $value, $match ) )
            return null;
        return $match[1];
    }

    /**
     * Decodes a site spec (JSON text or an array).
     *
     * @return array|null null with $error set
     */
    public static function decode( $input, &$error = null, $maxBytes = 4194304 )
    {
        $error = null;
        if ( is_string( $input ) && strlen( $input ) > $maxBytes )
        {
            $error = 'The site spec is larger than ' . $maxBytes . ' bytes.';
            return null;
        }
        $data = expLayoutsCoreSpecFormat::decode( $input, $error );
        if ( $data !== null && array_keys( $data ) === range( 0, count( $data ) - 1 ) && $data )
        {
            $error = 'The site spec must be a JSON object.';
            return null;
        }
        return $data;
    }

    public static function encode( $data )
    {
        return expLayoutsCoreSpecFormat::encode( $data, true );
    }

    /**
     * Replaces the references of a layout spec (block parameters that take a node or an object, collection items,
     * query parameters that take one) by the ids $resolve gives. A reference $resolve cannot resolve is an error.
     *
     * @param array $layout a layout spec
     * @param array $catalog the layout catalog (expLayoutsCoreSpecCatalog::build())
     * @param callable $resolve function( string $kind (node|object), string $item ): int|null
     * @param string $path JSON pointer of the layout spec in the site spec
     * @param array $errors receives array( code, path, message )
     * @param array $used receives the item ids referenced
     * @return array the layout spec with ids
     */
    public static function resolveLayout( array $layout, array $catalog, $resolve, $path, array &$errors, array &$used )
    {
        if ( isset( $layout['zones'] ) && is_array( $layout['zones'] ) )
            foreach ( $layout['zones'] as $zone => $data )
                if ( is_array( $data ) && isset( $data['blocks'] ) && is_array( $data['blocks'] ) )
                    $layout['zones'][$zone]['blocks'] = self::resolveBlocks( $data['blocks'], $catalog, $resolve, $path . '/zones/' . self::escape( $zone ) . '/blocks', $errors, $used );
        return $layout;
    }

    protected static function escape( $key )
    {
        return str_replace( array( '~', '/' ), array( '~0', '~1' ), (string)$key );
    }

    protected static function resolveBlocks( array $blocks, array $catalog, $resolve, $path, array &$errors, array &$used )
    {
        foreach ( $blocks as $index => $block )
        {
            if ( !is_array( $block ) )
                continue;
            $blockPath = $path . '/' . $index;
            $type = isset( $block['type'] ) && is_string( $block['type'] ) ? $block['type'] : null;
            $definition = $type !== null && isset( $catalog['blocks'][$type] ) ? $catalog['blocks'][$type] : null;
            if ( isset( $block['parameters'] ) && is_array( $block['parameters'] ) )
                foreach ( $block['parameters'] as $name => $value )
                {
                    $kind = $definition && isset( $definition['parameters'][$name]['reference'] ) ? $definition['parameters'][$name]['reference'] : null;
                    $blocks[$index]['parameters'][$name] = self::resolveValue( $value, $kind, $resolve, $blockPath . '/parameters/' . self::escape( $name ), $errors, $used );
                }
            if ( isset( $block['collection'] ) && is_array( $block['collection'] ) )
                $blocks[$index]['collection'] = self::resolveCollection( $block['collection'], $catalog, $resolve, $blockPath . '/collection', $errors, $used );
            if ( isset( $block['collections'] ) && is_array( $block['collections'] ) )
                foreach ( $block['collections'] as $key => $collection )
                    if ( is_array( $collection ) )
                        $blocks[$index]['collections'][$key] = self::resolveCollection( $collection, $catalog, $resolve, $blockPath . '/collections/' . self::escape( $key ), $errors, $used );
            if ( isset( $block['placeholders'] ) && is_array( $block['placeholders'] ) )
                foreach ( $block['placeholders'] as $name => $children )
                    if ( is_array( $children ) )
                        $blocks[$index]['placeholders'][$name] = self::resolveBlocks( $children, $catalog, $resolve, $blockPath . '/placeholders/' . self::escape( $name ), $errors, $used );
        }
        return $blocks;
    }

    protected static function resolveCollection( array $collection, array $catalog, $resolve, $path, array &$errors, array &$used )
    {
        if ( isset( $collection['items'] ) && is_array( $collection['items'] ) )
            foreach ( $collection['items'] as $index => $item )
                if ( is_array( $item ) )
                    foreach ( array( 'node', 'object' ) as $kind )
                        if ( isset( $item[$kind] ) )
                            $collection['items'][$index][$kind] = self::resolveValue( $item[$kind], $kind, $resolve, $path . '/items/' . $index . '/' . $kind, $errors, $used );
        if ( isset( $collection['query']['parameters'] ) && is_array( $collection['query']['parameters'] ) )
        {
            $type = isset( $collection['query']['type'] ) && is_string( $collection['query']['type'] ) ? $collection['query']['type'] : null;
            foreach ( $collection['query']['parameters'] as $name => $value )
            {
                $kind = $type !== null && isset( $catalog['queries'][$type]['parameters'][$name]['reference'] ) ? $catalog['queries'][$type]['parameters'][$name]['reference'] : null;
                $collection['query']['parameters'][$name] = self::resolveValue( $value, $kind, $resolve, $path . '/query/parameters/' . self::escape( $name ), $errors, $used );
            }
        }
        return $collection;
    }

    /**
     * A value with its reference replaced. A reference where no node or object is taken is left as it is (the
     * layout validator then judges the text).
     */
    public static function resolveValue( $value, $kind, $resolve, $path, array &$errors, array &$used )
    {
        $item = self::reference( $value );
        if ( $item === null || ( $kind !== 'node' && $kind !== 'object' ) )
            return $value;
        $used[$item] = true;
        $id = call_user_func( $resolve, $kind, $item );
        if ( $id === null )
        {
            $errors[] = array( 'code' => 'unknown_reference', 'path' => $path, 'message' => 'There is no content item "' . $item . '" in the spec.' );
            return $value;
        }
        if ( $id === false )
        {
            $errors[] = array( 'code' => 'reference_not_ready', 'path' => $path, 'message' => 'The content item "' . $item . '" has no ' . $kind . ' yet (it is not published).' );
            return $value;
        }
        return (int)$id;
    }
}
