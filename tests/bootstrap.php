<?php
/**
 * Bootstrap of the explayouts_core tests that need no kernel and no database: the transfer classes that do not
 * touch the database. expLayoutsCoreLayoutService is loaded too, as the importer extends it (nothing of it runs).
 *
 * @license GPL-2.0-or-later
 */
$classes = dirname( __DIR__ ) . '/classes/';
require_once $classes . 'explayoutscorelayoutservice.php';
require_once $classes . 'explayoutscoretransferformat.php';
require_once $classes . 'explayoutscoretransferreferences.php';
require_once $classes . 'explayoutscoretransferdiff.php';
require_once $classes . 'explayoutscoretransferimporter.php';
// The layout spec classes that need no database (format, schema, sanitizer, validator).
require_once $classes . 'explayoutscorespecformat.php';
require_once $classes . 'explayoutscorespecschema.php';
require_once $classes . 'explayoutscorespecsanitizer.php';
require_once $classes . 'explayoutscorespecvalidator.php';
require_once $classes . 'explayoutscorespecdiff.php';
require_once $classes . 'explayoutscorecontentfields.php';
require_once __DIR__ . '/lib/speccatalogfixture.php';
require_once $classes . 'explayoutscoresitespecxmltext.php';
// The site spec classes that need no database (format, validator; the rich text converter above).
require_once $classes . 'explayoutscorespeccatalog.php';
require_once $classes . 'explayoutscoresitespecformat.php';
require_once $classes . 'explayoutscoresitespecvalidator.php';
require_once __DIR__ . '/lib/sitespeccatalogfixture.php';
