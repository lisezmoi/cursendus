<?php
function headerValue(string $raw, string $name): string
{
  $headers = preg_replace('/\r?\n[ \t]+/', ' ', preg_split('/\r?\n\r?\n/', $raw, 2)[0]);
  return preg_match('/^' . $name . ':\s*(.*)$/im', $headers, $m) ? trim($m[1]) : '';
}

function parseMime(string $raw, array &$parts): void
{
  $type = headerValue($raw, 'Content-Type');
  $body = preg_split('/\r?\n\r?\n/', $raw, 2)[1] ?? '';
  if (preg_match('/boundary="?([^";\s]+)/i', $type, $m)) {
    foreach (preg_split('/\r?\n?--' . preg_quote($m[1], '/') . '(?:--)?/', $body) as $section) {
      if (trim($section) !== '') {
        parseMime(ltrim($section, "\r\n"), $parts);
      }
    }
    return;
  }
  $encoding = strtolower(headerValue($raw, 'Content-Transfer-Encoding'));
  if ($encoding === 'base64') {
    $body = base64_decode($body);
  } elseif ($encoding === 'quoted-printable') {
    $body = quoted_printable_decode($body);
  }
  if (preg_match('/charset="?([\w-]+)/i', $type, $m) && strtolower($m[1]) !== 'utf-8') {
    try {
      $body = mb_convert_encoding($body, 'UTF-8', $m[1]);
    } catch (Throwable $error) {
      $body = @iconv($m[1], 'UTF-8//IGNORE', $body) ?: $body;
    }
  }
  $type = strtolower($type);
  if (strpos($type, 'text/html') === 0) {
    $parts['html'] = ($parts['html'] ?? '') . $body;
  } elseif ($type === '' || strpos($type, 'text/plain') === 0) {
    $parts['plain'] = ($parts['plain'] ?? '') . $body;
  }
}

function htmlToText(string $html): string
{
  $html = preg_replace(
    ['/<blockquote.*?<\/blockquote>/is', '/<div[^>]*gmail_quote.*$/is', '/<div id="?(appendonsend|divRplyFwdMsg)".*$/is', '/<(strong|b)\b[^>]*>(.*?)<\/\1>/is', '/<(br|\/p|\/div|\/tr)[^>]*>/i'],
    ['', '', '', '**$2**', "\n"],
    $html
  );
  return html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
}

function decodedSubject(string $raw): string
{
  return mb_decode_mimeheader(headerValue($raw, 'Subject'));
}

function findPlayerForMail(string $raw, string $fullText): ?array
{
  $subject = decodedSubject($raw);
  if (preg_match('/ref ([a-z]{6})\.([0-9a-f]{12})/', $fullText . ' ' . $subject, $m)) {
    $game = loadGame($m[1]);
    foreach ($game['players'] ?? [] as $index => $player) {
      if (hash_equals($player['token'], $m[2])) {
        return [$game, $index];
      }
    }
    return null;
  }
  if (preg_match('/cursendus\W+([a-z]{6})/iu', $subject, $m) && ($game = loadGame($m[1]))) {
    $from = headerValue($raw, 'From');
    $sender = strtolower(preg_match('/<([^>]+)>/', $from, $address) ? $address[1] : $from);
    foreach ($game['players'] as $index => $player) {
      if (strtolower($player['email']) === $sender) {
        return [$game, $index];
      }
    }
  }
  return null;
}

function handleIncomingMail(string $raw): void
{
  $config = readConfig();
  $from = headerValue($raw, 'From');
  logLine('mail from ' . $from . ', subject: ' . decodedSubject($raw));
  $autoSubmitted = headerValue($raw, 'Auto-Submitted');
  if ($autoSubmitted !== '' && strtolower($autoSubmitted) !== 'no') {
    logLine('ignored: auto-submitted');
    return;
  }
  if (stripos($from, $config['from']) !== false) {
    logLine('ignored: sent by the game address itself');
    return;
  }
  $parts = [];
  parseMime($raw, $parts);
  $found = findPlayerForMail($raw, strip_tags(($parts['plain'] ?? '') . ($parts['html'] ?? '')));
  if ($found === null) {
    logLine('ignored: no game found');
    return;
  }
  [$game, $index] = $found;
  if ($game['winner'] !== null) {
    logLine('ignored: game ' . $game['id'] . ' is over');
    return;
  }
  if ($game['current'] !== $index) {
    logLine('game ' . $game['id'] . ': not the turn of player ' . $index);
    sendMail($game['players'][$index]['email'], 'Cursendus ⌘ ' . ucfirst($game['id']), '<p>It is not your turn yet. You will get a mail when your opponent has played.</p>', $game['id']);
    return;
  }
  $text = trim($parts['plain'] ?? '') !== '' ? $parts['plain'] : htmlToText($parts['html'] ?? '');
  $orders = parseReply($text);
  if ($orders === null) {
    logLine('game ' . $game['id'] . ': no valid orders in: ' . substr(preg_replace('/\s+/', ' ', $text), 0, 200));
    preg_match('/\[([^\]]{0,60})\]|\*\*([^*]{1,60})\*\*/', preg_replace('/^\s*>.*$/m', '', $text), $seen);
    $shown = $seen[2] ?? $seen[1] ?? null;
    sendGameMail($game, $index, 'No valid orders found' . ($shown !== null ? ' in "' . escape($shown) . '"' : ' (no brackets found)') . '. Use u, d, l, r (or n, e, s, w) for the steps, then an action (shock, obstacle, fire, ice, elixir, bat) and a square like F9 when needed, between [ ] or ** **. <br> Examples: ' . orderExample('uul shock A2') . ' = moves up, up, left, Magic Shock on A2 <br> ' . orderExample('ld fire') . ' = moves left, down, then casts fire from the inventory.');
    return;
  }
  $problem = ordersProblem($orders);
  if ($problem !== null) {
    logLine('game ' . $game['id'] . ': invalid orders: ' . $problem);
    sendGameMail($game, $index, $problem);
    return;
  }
  $action = $orders['actions'][0] ?? null;
  logLine('game ' . $game['id'] . ': player ' . $index . ' plays "' . $orders['moves'] . '"' . ($action ? ' ' . $action : '') . ($orders['target'] ? ' target ' . squareName(...$orders['target']) : ''));
  playTurn($game, $index, $orders['moves'], $action, $orders['target']);
  saveGame($game);
  sendGameMail($game, 1 - $index);
  sendGameMail($game, $index);
}

function pollInbox()
{
  $config = readConfig();
  $host = ($config['imap'] ?? '') ?: preg_replace('/^smtp([.-])/i', 'imap$1', $config['host'] ?? '');
  if ($host === '' || empty($config['user'])) {
    logLine('poll: IMAP host or user missing');
    return false;
  }
  if (!is_dir(DATA_DIR)) {
    mkdir(DATA_DIR, 0700, true);
  }
  $lock = fopen(DATA_DIR . 'lock', 'c');
  if (!flock($lock, LOCK_EX | LOCK_NB)) {
    return 0;
  }
  $socket = @stream_socket_client('ssl://' . $host . ':993', $errorCode, $errorText, 10);
  if (!$socket) {
    logLine('poll: cannot connect to ' . $host);
    return false;
  }
  stream_set_timeout($socket, 20);
  $counter = 0;
  $talk = function (string $command) use ($socket, &$counter): string {
    $tag = 'c' . (++$counter);
    fwrite($socket, "$tag $command\r\n");
    $reply = '';
    while ($line = fgets($socket)) {
      $reply .= $line;
      if (strpos($line, $tag . ' ') === 0) {
        break;
      }
    }
    return $reply;
  };
  fgets($socket);
  if (!preg_match('/^c1 OK/m', $talk('LOGIN "' . addcslashes($config['user'], '\\"') . '" "' . addcslashes($config['pw'], '\\"') . '"'))) {
    logLine('poll: IMAP login failed');
    fclose($socket);
    return false;
  }
  $talk('SELECT INBOX');
  preg_match('/\* SEARCH([\d ]*)/', $talk('SEARCH UNSEEN'), $found);
  $ids = array_filter(explode(' ', trim($found[1] ?? '')));
  if ($ids) {
    logLine('poll: ' . count($ids) . ' unread mail(s)');
  }
  foreach ($ids as $id) {
    $reply = $talk("FETCH $id BODY.PEEK[]");
    if (preg_match('/\{(\d+)\}\r\n/', $reply, $literal, PREG_OFFSET_CAPTURE)) {
      try {
        handleIncomingMail(substr($reply, $literal[0][1] + strlen($literal[0][0]), (int) $literal[1][0]));
      } catch (Throwable $error) {
        logLine('error: ' . $error->getMessage());
      }
    }
    $talk("STORE $id +FLAGS (\\Seen)");
  }
  $talk('LOGOUT');
  fclose($socket);
  return count($ids);
}
