<?php
chdir(__DIR__);
foreach (['config', 'styles', 'lib/storage', 'lib/game', 'lib/parser', 'lib/mail', 'lib/inbox', 'lib/render', 'lib/pages'] as $file) {
  require_once __DIR__ . '/' . $file . '.php';
}

if (PHP_SAPI != 'cli') {
  echo css('staticpages', '', true);
}
if (PHP_SAPI === 'cli') {
  $count = pollInbox();
  echo $count === false ? "failed, see data/log.php\n" : "$count unread mail(s) processed\n";
} elseif (isset($_GET['poll'])) {
  echo pollInbox() === false ? 'imap failed' : 'Turn processed ✔';
  echo '<br>'.pollinbox().' emails processed.';
} elseif (isset($_GET['g'])) {
  gamePage((string) $_GET['g'], (string) ($_GET['t'] ?? ''));
} elseif (isset($_GET['setup'])) {
  setupPage();
} elseif (($_POST['new'] ?? '') && filter_var($_POST['e1'] ?? '', FILTER_VALIDATE_EMAIL) && filter_var($_POST['e2'] ?? '', FILTER_VALIDATE_EMAIL)) {
  newGamePage();
} else {
  homePage();
}
