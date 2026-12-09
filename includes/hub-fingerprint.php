<?php
/**
 * GSM Vortex - fingerprint of the plugin files (2.92). Plain PHP, no WordPress: the same code runs in the plugin
 * (sent to the hub on verify + every hour) and in tools/vortex-release-fingerprint.php (registers an official build on
 * the hub), so both always count the same way. Files that never ship (CLAUDE.md, ROADMAP.md, composer.*, .DS_Store)
 * are skipped. Result: sha256 over "path:sha256" of every file, total bytes, number of files.
 * The release tool defines ABSPATH itself before loading this file.
 */

if (!defined('ABSPATH')) exit;

if (!function_exists('gsmVtxPluginFingerprint')) {
	function gsmVtxPluginFingerprint($dir) {
		$dir = rtrim($dir, '/\\');
		# hub-update.php: only in the build from the hub, not in the WordPress.org build - both must count the same (2.93)
		$skip = ['CLAUDE.md', 'ROADMAP.md', 'composer.json', 'composer.lock', '.DS_Store', 'hub-update.php'];
		$list = [];
		$size = 0;
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
			if (!$f->isFile() || in_array($f->getFilename(), $skip, true)) continue;
			$rel = str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1));
			$list[$rel] = hash_file('sha256', $f->getPathname());
			$size += $f->getSize();
		}
		ksort($list);
		$joined = '';
		foreach ($list as $rel => $h) $joined .= $rel . ':' . $h . "\n";
		return ['hash' => hash('sha256', $joined), 'size' => $size, 'files' => count($list)];
	}
}
