<?php
/**
 * A stand-in for expLayoutsCoreSpecService in the tron program test: one layout "spring" (a title block in "main"),
 * a draft, a published version, a history and rules, all in memory, answering like the service (ok, error codes,
 * dry runs with the real expLayoutsCoreSpecDiff, unchanged, base fingerprints).
 *
 * @license GPL-2.0-or-later
 */
class TronProgramTestService
{
    public $calls = array();
    public $userIds = array();
    public $lastOptions = array();
    public $lastArgs = array();
    public $publishedTitle = 'Old';
    public $draft = null;
    public $history = array();
    public $rules = array();

    private function note( string $method, array $args, array $options = array() ): void
    {
        $this->calls[] = $method;
        $this->lastArgs = $args;
        $this->lastOptions = $options;
    }

    private static function specOf( string $title ): array
    {
        return array( 'format' => 'exponential-layouts-spec', 'version' => 1,
                      'layout' => array( 'identifier' => 'spring', 'name' => 'Spring', 'type' => 'layout_1', 'shared' => false ),
                      'zones' => array( 'main' => array( 'link' => null, 'blocks' => array( array( 'type' => 'title', 'parameters' => array( 'title' => $title ) ) ) ) ) );
    }

    public function draftTitle(): string
    {
        return $this->draft !== null ? $this->draft : $this->publishedTitle;
    }

    private function fingerprint( ?string $title = null ): string
    {
        return md5( 'spring|' . ( $title === null ? $this->draftTitle() : $title ) );
    }

    private static function fail( string $code, string $message, array $extra = array() ): array
    {
        return array( 'ok' => false, 'error' => array( 'code' => $code, 'message' => $message ) ) + $extra;
    }

    public function listLayouts()
    {
        $this->note( 'listLayouts', array() );
        return array( 'ok' => true, 'layouts' => array( array( 'identifier' => 'spring' ) ) );
    }

    public function getLayout( $ref, $which = 'current' )
    {
        $this->note( 'getLayout', array( $ref, $which ) );
        if ( $ref !== 'spring' )
            return self::fail( 'not_found', 'There is no layout "' . $ref . '".' );
        return array( 'ok' => true, 'layout' => array( 'identifier' => 'spring' ), 'spec' => self::specOf( $this->draftTitle() ),
                      'fingerprint' => $this->fingerprint(), 'revision' => count( $this->history ), 'rules' => $this->rules );
    }

    public function layoutTypes()
    {
        $this->note( 'layoutTypes', array() );
        return array( 'ok' => true, 'layout_types' => array(), 'allowed_groups' => array( 'site' ), 'shared_layouts' => array() );
    }

    public function blockDefinitions( $only = null, $group = null )
    {
        $this->note( 'blockDefinitions', array( $only, $group ) );
        return array( 'ok' => true, 'blocks' => array(), 'unknown' => array(), 'limits' => array() );
    }

    public function queryTypes()
    {
        return array( 'ok' => true, 'queries' => array() );
    }

    public function specSchema()
    {
        return array( 'ok' => true, 'schema' => array( 'type' => 'object' ) );
    }

    public function validate( $spec, $ref = null )
    {
        $this->note( 'validate', array( $spec, $ref ) );
        $spec = is_string( $spec ) ? json_decode( $spec, true ) : $spec;
        return is_array( $spec ) ? array( 'ok' => true, 'spec' => $spec, 'warnings' => array(), 'counts' => array() ) : self::fail( 'invalid_spec', 'not JSON' );
    }

    public function history( $ref, $limit = 50 )
    {
        $rows = array_reverse( $this->history );
        $canUndo = false;
        foreach ( $rows as $row )
            if ( $row['operation'] !== 'undo' && !$row['reverted_by'] )
            {
                $canUndo = true;
                break;
            }
        return array( 'ok' => true, 'layout' => 'spring', 'history' => $rows, 'can_undo' => $canUndo, 'can_redo' => false );
    }

    public function putSpec( $spec, array $options = array() )
    {
        return $this->applySpec( 'spring', $spec, $options );
    }

    public function applySpec( $ref, $spec, array $options = array() )
    {
        $this->note( 'applySpec', array( $ref, $spec ), $options );
        $spec = is_string( $spec ) ? json_decode( $spec, true ) : $spec;
        $block = $spec['zones']['main']['blocks'][0] ?? null;
        if ( !$block || $block['type'] !== 'title' )
            return self::fail( 'invalid_spec', 'The spec has 1 error(s); nothing was changed.',
                array( 'errors' => array( array( 'code' => 'unknown_block_type', 'path' => '/zones/main/blocks/0/type', 'message' => 'Unknown block type.' ) ) ) );
        if ( !empty( $options['base_fingerprint'] ) && $options['base_fingerprint'] !== $this->fingerprint() )
            return self::fail( 'conflict', 'The layout changed since you read it.' );
        $title = (string)$block['parameters']['title'];
        $diff = expLayoutsCoreSpecDiff::diff( self::specOf( $this->draftTitle() ), self::specOf( $title ) );
        if ( !empty( $options['dry_run'] ) )
            return array( 'ok' => true, 'dry_run' => true, 'layout' => 'spring', 'create' => false, 'spec' => self::specOf( $title ),
                          'warnings' => array(), 'counts' => array(), 'fingerprint' => $this->fingerprint(), 'diff' => $diff );
        if ( $title === $this->draftTitle() )
            return array( 'ok' => true, 'unchanged' => true, 'layout' => 'spring', 'fingerprint' => $this->fingerprint() );
        $before = $this->draft;
        $this->draft = $title;
        $this->history[] = array( 'id' => count( $this->history ) + 1, 'revision' => count( $this->history ) + 1, 'operation' => 'apply',
                                  'reverted_by' => 0, 'before_title' => $before );
        return array( 'ok' => true, 'layout' => 'spring', 'revision' => count( $this->history ), 'history_id' => count( $this->history ),
                      'fingerprint' => $this->fingerprint(), 'diff' => $diff );
    }

    public function publish( $ref, array $options = array() )
    {
        $this->note( 'publish', array( $ref ), $options );
        if ( $this->draft === null )
            return self::fail( 'no_draft', 'No draft.' );
        if ( !empty( $options['base_fingerprint'] ) && $options['base_fingerprint'] !== $this->fingerprint() )
            return self::fail( 'conflict', 'The draft changed since you reviewed it.', array( 'fingerprint' => $this->fingerprint() ) );
        $diff = expLayoutsCoreSpecDiff::diff( self::specOf( $this->publishedTitle ), self::specOf( $this->draft ), false );
        if ( !empty( $options['dry_run'] ) )
            return array( 'ok' => true, 'dry_run' => true, 'layout' => 'spring', 'fingerprint' => $this->fingerprint(), 'diff' => $diff,
                          'effects' => array( 'the draft goes live' ), 'rules' => array() );
        $this->publishedTitle = $this->draft;
        $this->draft = null;
        $this->history[] = array( 'id' => count( $this->history ) + 1, 'revision' => count( $this->history ) + 1, 'operation' => 'publish', 'reverted_by' => 0 );
        return array( 'ok' => true, 'layout' => 'spring', 'fingerprint' => $this->fingerprint(), 'diff' => $diff, 'effects' => array( 'the draft goes live' ) );
    }

    public function setRule( $ref, $rule, array $options = array() )
    {
        $this->note( 'setRule', array( $ref, $rule ), $options );
        if ( !empty( $rule['enabled'] ) && empty( $options['allow_live'] ) )
            return self::fail( 'live_change_not_allowed', 'An enabled rule changes the site at once.' );
        if ( !empty( $options['dry_run'] ) )
            return array( 'ok' => true, 'dry_run' => true, 'layout' => 'spring', 'rule' => $rule );
        $this->rules[] = $rule + array( 'enabled' => false );
        return array( 'ok' => true, 'layout' => 'spring', 'rule' => end( $this->rules ) );
    }

    public function undo( $ref, array $options = array() )
    {
        $this->note( 'undo', array( $ref ), $options );
        for ( $i = count( $this->history ) - 1; $i >= 0; $i-- )
            if ( $this->history[$i]['operation'] === 'apply' && !$this->history[$i]['reverted_by'] )
            {
                $this->draft = $this->history[$i]['before_title'];
                $this->history[] = array( 'id' => count( $this->history ) + 1, 'revision' => count( $this->history ) + 1, 'operation' => 'undo', 'reverted_by' => 0 );
                $this->history[$i]['reverted_by'] = count( $this->history );
                return array( 'ok' => true, 'layout' => 'spring', 'operation' => 'undo' );
            }
        return self::fail( 'nothing_to_undo', 'There is nothing to undo.' );
    }

    public function redo( $ref, array $options = array() )
    {
        return self::fail( 'nothing_to_undo', 'There is nothing to redo.' );
    }
}
