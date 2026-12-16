<?php
/**
 * Build script: produces farovation-wp-doctor-central.zip and checksums.
 *
 * @package Farovation_WpDoctor_Central
 */

$root = dirname( __DIR__ );

$exclude = array( '/tests', '/build', '/vendor', '/.git', '/composer.lock' );

$files = array();
$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	if ( ! $file->isFile() ) {
		continue;
	}
	$rel  = '/' . str_replace( '\\', '/', ltrim( substr( $file->getPathname(), strlen( $root ) ), '/\\' ) );
	$skip = false;
	foreach ( $exclude as $pattern ) {
		if ( 0 === strpos( $rel, $pattern ) ) {
			$skip = true;
			break;
		}
	}
	if ( ! $skip ) {
		$files[] = $rel;
	}
}
sort( $files );

$zip_path = dirname( $root ) . '/farovation-wp-doctor-central.zip';
@unlink( $zip_path );
$zip = new ZipArchive();
if ( true !== $zip->open( $zip_path, ZipArchive::CREATE ) ) {
	fwrite( STDERR, "Cannot create {$zip_path}\n" );
	exit( 1 );
}
foreach ( $files as $rel ) {
	$zip->addFile( $root . $rel, 'farovation-wp-doctor-central' . $rel );
}
$zip->close();

$sums = array();
foreach ( $files as $rel ) {
	$sums[] = hash_file( 'sha256', $root . $rel ) . '  farovation-wp-doctor-central' . $rel;
}
$sums[] = hash_file( 'sha256', $zip_path ) . '  farovation-wp-doctor-central.zip';
file_put_contents( dirname( $root ) . '/farovation-wp-doctor-central-checksums.txt', implode( "\n", $sums ) . "\n" );

echo "Created {$zip_path} with " . count( $files ) . " files\n";
echo 'Zip sha256: ' . hash_file( 'sha256', $zip_path ) . "\n";