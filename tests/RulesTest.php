<?php
/**
 * Plain PHP tests of the rules and the QR encoder: php tests/RulesTest.php
 *
 * @package Megventure\Woo\ProductPassport
 */

// phpcs:ignoreFile
if ( ! defined( 'ABSPATH' ) ) {
	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}
	define( 'ABSPATH', __DIR__ );
}
require __DIR__ . '/../includes/class-rules.php';
require __DIR__ . '/../includes/class-qr.php';

use Megventure\Woo\ProductPassport\Rules as R;
use Megventure\Woo\ProductPassport\Qr;

$count = 0;
$failed = 0;
function is( $expected, $actual, $label ) {
	global $count, $failed;
	++$count;
	if ( $expected !== $actual ) {
		++$failed;
		echo "FAIL $label: " . var_export( $actual, true ) . "\n";
	}
}

is( '12.5', R::number( '12,50', 100 ), 'comma decimal' );
is( '0', R::number( '0', 100 ), 'zero is a value' );
is( '0.5', R::number( '00.50', 100 ), 'leading zeros' );
is( '', R::number( '  ', 100 ), 'empty' );
foreach ( array( '1e3', 'Infinity', 'NaN', '-1', '+1', 'abc', '101', '1.000,5', '1 000', "5\n5", str_repeat( '9', 40 ) ) as $bad ) {
	is( null, R::number( $bad, 100 ), "refuse $bad" );
}
is( null, R::number( array( '1' ), 100 ), 'refuse array' );
is( null, R::number( '2.5', 200, true ), 'integer refuses decimals' );
is( null, R::clean( 'takeback_url', 'javascript:alert(1)' ), 'javascript url' );
is( null, R::clean( 'takeback_url', 'https://a.example/"><script>' ), 'markup url' );
is( 'https://a.example/x?y=1', R::clean( 'takeback_url', 'https://a.example/x?y=1' ), 'url' );
is( null, R::clean( 'importer_email', 'nobody' ), 'bad e-mail' );
is( 'TR', R::clean( 'country', 'tr' ), 'country' );
is( null, R::clean( 'country', 'Turkey' ), 'country name refused' );
is( 'alert(1) x', R::clean( 'model', "<b>alert(1)</b>\n x" ), 'tags stripped' );
is( "a\nb", R::clean( 'care', "a\r\nb" ), 'newlines kept' );
is( 64, strlen( R::clean( 'model', str_repeat( 'a', 200 ) ) ), 'length cut' );

$row = R::csv_row( array( 'published' => 'yes', 'materials' => 'Oak|abc', 'recycled_content' => '1e3', 'model' => 'M1', 'care' => '__CLEAR__', 'batch' => ' ', 'takeback_url' => 'javascript:x' ) );
is( array( 'model' => 'M1', 'care' => '' ), $row[0], 'csv keeps the valid cells' );
is( null, $row[1], 'csv published refused' );
is( 4, $row[2], 'csv refused cells counted' );
$row = R::csv_row( array( 'published' => '1', 'materials' => 'Cotton|80|0', 'country' => 'tr' ) );
is( array( '1', 0 ), array( $row[1], $row[2] ), 'csv all valid' );
is( 1, R::csv_row( array( 'materials' => ';|' ) )[2], 'csv materials without a name' );

$parsed = R::parse_materials( 'Cotton|80|0;Polyester|20|100; ;Glue|abc' );
is( 3, count( $parsed[0] ), 'materials' );
is( array( 'Glue' ), $parsed[1], 'refused share reported' );
is( 'Cotton|80|0;Polyester|20|100;Glue||', R::format_materials( $parsed[0] ), 'round trip' );
is( 100.0, R::share_total( $parsed[0] ), 'share total' );

$merged = R::merge( array( array( 'recycled_content' => '0', 'batch' => '' ), array( 'recycled_content' => '40', 'batch' => 'B2', 'materials' => array( array( 'name' => 'Oak' ) ) ) ) );
is( '0', $merged['recycled_content'], 'own zero wins over default' );
is( 'B2', $merged['batch'], 'empty inherits' );
is( 'Oak', $merged['materials'][0]['name'], 'materials inherit' );
is( true, R::is_empty( R::normalize( 'junk' ) ), 'junk record is empty' );

list( $record, $errors ) = R::apply( array( 'warranty_months' => 'two', 'batch' => 'N' ), array( 'warranty_months' => '24' ) );
is( '24', $record['warranty_months'], 'refused keeps old' );
is( array( 'warranty_months' ), $errors, 'refused reported' );
is( 'N', $record['batch'], 'valid saved' );
is( array(), R::apply( array( 'materials' => '' ), array( 'materials' => array( array( 'name' => 'Oak' ) ) ) )[0]['materials'], 'all rows removed' );

is( 1, count( R::documents( array( array( 'id' => '5' ), array( 'id' => '5' ), array( 'id' => '0' ), array( 'id' => '-3' ) ) ) ), 'documents' );
is( true, R::is_uid( str_repeat( 'a1', 16 ) ), 'uid' );
is( false, R::is_uid( str_repeat( 'a1', 16 ) . "\n" ), 'uid with newline' );

is( 21, count( Qr::encode( 'hello' ) ), 'qr version 1' );
is( 37, count( Qr::encode( str_repeat( 'a', 80 ) ) ), 'qr version 5' );
is( 77, count( Qr::encode( str_repeat( 'a', 412 ) ) ), 'qr version 15' );
is( array(), Qr::encode( str_repeat( 'a', 413 ) ), 'qr too long' );
is( array(), Qr::encode( '' ), 'qr empty' );

// Stored values are checked again.
$n = R::normalize( array( 'recycled_content' => '1e999', 'carbon_footprint' => 'INF', 'warranty_months' => '-5', 'takeback_url' => 'javascript:x', 'country' => 'zz9', 'batch' => array( 'x' ) ) );
foreach ( array( 'recycled_content', 'carbon_footprint', 'warranty_months', 'takeback_url', 'country', 'batch' ) as $key ) {
	is( '', $n[ $key ], "stored junk $key" );
}
// Every numeric field refuses the same things and keeps the old value.
foreach ( array( 'recycled_content', 'repairability', 'spare_parts_years', 'warranty_months', 'carbon_footprint' ) as $key ) {
	foreach ( array( 'INF', '-INF', 'NAN', '1e2', '0x1A', '-1', 'ten', '9999999999', '1,2,3' ) as $bad ) {
		list( $r, $e ) = R::apply( array( $key => $bad ), array( $key => '7' ) );
		is( array( '7', array( $key ) ), array( $r[ $key ], $e ), "$key refuses $bad" );
	}
}
// "<" that is not a tag stays.
is( 'lead <0.1% by weight', R::clean( 'substances', 'lead <0.1% by weight' ), 'less-than kept' );
is( 'B <2', R::clean( 'batch', 'B <2' ), 'less-than kept in a line' );
is( 'a b', R::clean( 'care', 'a <!-- x --><br/>b' ), 'tags and comments removed' );
// Unreadable encoding keeps the old value.
list( $r, $e ) = R::apply( array( 'care' => "Y\xfckama", 'model' => "M\xfc", 'materials' => array( array( 'name' => "P\xfc" ) ) ), array( 'care' => 'old', 'model' => 'M1', 'materials' => array( array( 'name' => 'Oak' ) ) ) );
is( array( 'old', 'M1', 'Oak' ), array( $r['care'], $r['model'], $r['materials'][0]['name'] ), 'bad utf-8 keeps old' );
is( array( 'model', 'care', 'materials' ), $e, 'bad utf-8 reported' );
// A refused share keeps the stored one.
list( $r, $e, $bad ) = R::apply( array( 'materials' => array( array( 'name' => 'Cotton', 'share' => '1e2', 'recycled' => 'NaN' ), array( 'name' => 'New', 'share' => 'x' ) ) ), array( 'materials' => array( array( 'name' => 'Cotton', 'share' => '80', 'recycled' => '10' ) ) ) );
is( array( '80', '10', '' ), array( $r['materials'][0]['share'], $r['materials'][0]['recycled'], $r['materials'][1]['share'] ), 'refused share keeps old' );
is( array( 'Cotton', 'New' ), $bad, 'refused share named' );

echo "$count tests, $failed failed\n";
exit( $failed ? 1 : 0 );
