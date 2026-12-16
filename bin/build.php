<?php
/**
 * Build script: produces farovation-wp-doctor.zip and checksums.
 *
 * Usage: composer build  (or: php bin/build.php)
 *
 * @package Farovation_WpDoctor
 */

$root = dirname( __DIR__ );

$exclude = array(
	'/central',           // Separate plugin; ships as its own zip.
	'/tests',
	'/build',
	'/vendor',
	'/.git',
	'/phpunit.xml.dist',
	'/composer.lock',
);

$files = array();
$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	if ( ! $file->isFile() ) {
		continue;
	}
	$rel = '/' . str_replace( '\\', '/', ltrim( substr( $file->getPathname(), strlen( $root ) ), '/\\' ) );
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

$zip_path = dirname( $root ) . '/farovation-wp-doctor.zip';
@unlink( $zip_path );

$zip = new ZipArchive();
if ( true !== $zip->open( $zip_path, ZipArchive::CREATE ) ) {
	fwrite( STDERR, "Cannot create {$zip_path}\n" );
	exit( 1 );
}

foreach ( $files as $rel ) {
	$zip->addFile( $root . $rel, 'farovation-wp-doctor' . $rel );
}
$zip->close();

echo "Created {$zip_path} with " . count( $files ) . " files\n";

// Checksums (sha256) per file relative to the plugin root.
$checksum_lines = array();
foreach ( $files as $rel ) {
	$hash                = hash_file( 'sha256', $root . $rel );
	$checksum_lines[]    = $hash . "  farovation-wp-doctor" . $rel;
}
$checksum_lines[] = hash_file( 'sha256', $zip_path ) . "  farovation-wp-doctor.zip";

$checksum_path = dirname( $root ) . '/farovation-wp-doctor-checksums.txt';
file_put_contents( $checksum_path, implode( "\n", $checksum_lines ) . "\n" );

echo "Created {$checksum_path}\n";
echo "Files: " . count( $files ) . "\n";
echo "Zip sha256: " . hash_file( 'sha256', $zip_path ) . "\n";