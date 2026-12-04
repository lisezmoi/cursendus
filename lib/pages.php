<?php
function pageStart(): void
{
  echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Cursendus</title><body bgcolor="#000" text="#ccc" link="#ACAC63" vlink="#ACAC63" style="font-family:serif;text-align:center">';
}

function checkAdmin(array $config): bool
{
  return !empty($config['adm']) && password_verify($_POST['adm'] ?? '', $config['adm']);
}

function homePage(string $message = ''): void
{
  $config = readConfig();
  pageStart();
  echo '<img src="public/logo.gif" alt="Cursendus">';
  if (empty($config['from'])) {
    echo '<p><a href="?setup">Set up the email first</a>';
    return;
  }
  echo '<p>' . escape($message) . '<p>Sorcerer duels, played by email.<form method="post"><input type="hidden" name="new" value="1">'
    . '<input type="email" name="e1" placeholder="Amthyst email" required> <input type="email" name="e2" placeholder="Dr. Black email" required> '
    . '<input type="password" name="adm" placeholder="admin password" required> <button>New game</button></form>'
    . '<p>Replies are read by a scheduled task every minute: <code>php ' . escape(__DIR__ . '/../index.php') . '</code><p><a href="?setup">Email setup</a>';
}

function gamePage(string $id, string $token): void
{
  $game = loadGame($id);
  foreach ($game['players'] ?? [] as $index => $player) {
    if (hash_equals($player['token'], $token)) {
      echo mailHtml($game, $index);
      return;
    }
  }
  http_response_code(404);
  echo 'Game not found.';
}

function newGamePage(): void
{
  $config = readConfig();
  if (!checkAdmin($config)) {
    homePage('Wrong admin password.');
    return;
  }
  $game = createGame(trim($_POST['e1']), trim($_POST['e2']));
  saveGame($game);
  $sent = sendGameMail($game, 0);
  $sent = sendGameMail($game, 1) && $sent;
  pageStart();
  echo '<img src="public/logo-min.gif" alt="Cursendus"><p>Game ' . escape(ucfirst($game['id'])) . ' created. '
    . ($sent ? 'The mails are sent, Amthyst plays first.' : 'Mail sending failed, check the email setup and data/log.php.')
    . '<p><a href="index.php">Back</a>';
}

function setupPage(): void
{
  $config = readConfig();
  $message = '';
  if ($_POST) {
    if (!empty($config['adm']) && !checkAdmin($config)) {
      $message = 'Wrong admin password.';
    } elseif (($_POST['adm'] ?? '') === '') {
      $message = 'Choose an admin password.';
    } else {
      $saved = [];
      foreach (['host', 'port', 'sec', 'imap', 'user', 'from', 'url'] as $field) {
        $saved[$field] = trim($_POST[$field] ?? '');
      }
      if ($saved['url'] === '') {
        $saved['url'] = autoSiteUrl();
      }
      $saved['pw'] = ($_POST['pw'] ?? '') !== '' ? $_POST['pw'] : ($config['pw'] ?? '');
      $saved['adm'] = $config['adm'] ?? password_hash($_POST['adm'], PASSWORD_DEFAULT);
      writeData(DATA_DIR . 'config.php', $saved);
      $config = $saved;
      $message = 'Saved.';
      $testAddress = trim($_POST['to'] ?? '');
      if (filter_var($testAddress, FILTER_VALIDATE_EMAIL)) {
        $message .= sendMail($testAddress, 'Cursendus ⌘ test', '<p>It works.</p>') ? ' Test mail sent.' : ' Test mail failed.';
      }
      $message .= pollInbox() === false ? ' Inbox login failed (IMAP host, user, password, IMAP enabled?).' : ' Inbox OK.';
    }
  }
  pageStart();
  $c = $config;
  $e = 'escape';
  echo '<h3>Email setup</h3><p>' . $e($message) . '<form method="post">';
  echo '<p>SMTP host (empty = PHP mail()) <input name="host" value="' . $e($c['host'] ?? '') . '"><br>Port <input name="port" size="4" value="' . $e($c['port'] ?? '465') . '"> ';
  echo '<select name="sec">';
  foreach (['ssl' => 'SSL (465)', 'tls' => 'STARTTLS (587)', '' => 'None'] as $value => $label) {
    echo '<option value="' . $value . '"' . (($c['sec'] ?? 'ssl') === $value ? ' selected' : '') . '>' . $label . '</option>';
  }
  echo '</select>';
  echo '<br>IMAP host (empty = guessed from SMTP host) <input name="imap" value="' . $e($c['imap'] ?? '') . '">';
  echo '<br>User (server email) <input name="user" value="' . $e($c['user'] ?? '') . '"><br>Password of user email <input type="password" name="pw" placeholder="unchanged if empty">';
  echo '<br>From address <input type="email" name="from" value="' . $e($c['from'] ?? '') . '" required>';
  echo '<br>Public URL of this folder (optional) <input name="url" value="' . $e($c['url'] ?? '') . '">';
  echo '<br>Send a test mail to <input type="email" name="to">';
  echo '<br>Choose an admin password <input type="password" name="adm" required> <button>Save</button></form><p><a href="index.php">Back</a>';
}
