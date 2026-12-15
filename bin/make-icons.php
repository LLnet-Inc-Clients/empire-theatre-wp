<?php
// Builds the order-desk app icons: gold "E" on cinema red.
foreach ( array( 192, 512 ) as $s ) {
	$im   = imagecreatetruecolor( $s, $s );
	$red  = imagecolorallocate( $im, 0x6e, 0x0f, 0x1c );
	$gold = imagecolorallocate( $im, 0xf4, 0xc3, 0x4d );
	imagefilledrectangle( $im, 0, 0, $s, $s, $red );
	$u = $s / 12; // Grid unit.
	// Letter E built from rectangles, centred in the safe zone.
	imagefilledrectangle( $im, (int) ( 4 * $u ), (int) ( 3 * $u ), (int) ( 5.4 * $u ), (int) ( 9 * $u ), $gold );
	imagefilledrectangle( $im, (int) ( 4 * $u ), (int) ( 3 * $u ), (int) ( 8 * $u ), (int) ( 4.2 * $u ), $gold );
	imagefilledrectangle( $im, (int) ( 4 * $u ), (int) ( 5.4 * $u ), (int) ( 7.4 * $u ), (int) ( 6.6 * $u ), $gold );
	imagefilledrectangle( $im, (int) ( 4 * $u ), (int) ( 7.8 * $u ), (int) ( 8 * $u ), (int) ( 9 * $u ), $gold );
	// Marquee dots.
	for ( $i = 1; $i < 12; $i += 2 ) {
		imagefilledellipse( $im, (int) ( $i * $u ), (int) ( 1.3 * $u ), (int) ( 0.5 * $u ), (int) ( 0.5 * $u ), $gold );
		imagefilledellipse( $im, (int) ( $i * $u ), (int) ( 10.7 * $u ), (int) ( 0.5 * $u ), (int) ( 0.5 * $u ), $gold );
	}
	imagepng( $im, $argv[1] . "/desk-$s.png", 9 );
}
