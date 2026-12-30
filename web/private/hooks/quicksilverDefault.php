<?php

/**
 * @file
 * Default commands for Quicksilver on Pantheon.
 *
 * See https://docs.pantheon.io/guides/quicksilver.
 */
ob_start();
require_once 'inc/copyGinCss.php';

$drushCommands = [
  'deploy' => [
    '--yes',
  ],
];

// Iterate over each drush command and execute it on the system.
foreach ($drushCommands as $subCommand => $args) {
  $command = "drush {$subCommand} " . implode(' ', $args);
  echo sprintf('Running %s...', $command);
  passthru($command, $status);
  if ($status !== 0) {
    http_response_code(500);
    echo sprintf('Command failed with status %d.', $status);
    exit($status);
  }
}

echo 'All drush commands have been executed!';

exit(0);
