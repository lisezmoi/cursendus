<?php
function smtpSend(array $config, string $to, string $subject, string $headers, string $body): bool
{
  $socket = @fsockopen(($config['sec'] === 'ssl' ? 'ssl://' : '') . $config['host'], (int) $config['port'], $errorCode, $errorText, 10);
  if (!$socket) {
    logLine('smtp: cannot connect to ' . $config['host'] . ' ' . $errorText);
    return false;
  }
  stream_set_timeout($socket, 10);
  $talk = function (?string $command = null) use ($socket): string {
    if ($command !== null) {
      fwrite($socket, $command . "\r\n");
    }
    $reply = '';
    while ($line = fgets($socket, 512)) {
      $reply .= $line;
      if (substr($line, 3, 1) !== '-') {
        break;
      }
    }
    return $reply;
  };
  $talk();
  $talk('EHLO cursendus');
  if ($config['sec'] === 'tls') {
    $talk('STARTTLS');
    stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
    $talk('EHLO cursendus');
  }
  if ($config['user'] !== '') {
    $talk('AUTH LOGIN');
    $talk(base64_encode($config['user']));
    $talk(base64_encode($config['pw']));
  }
  $talk('MAIL FROM:<' . $config['from'] . '>');
  $talk('RCPT TO:<' . $to . '>');
  $talk('DATA');
  $reply = $talk("To: $to\r\nSubject: $subject\r\n$headers\r\n\r\n$body\r\n.");
  $talk('QUIT');
  fclose($socket);
  if (substr($reply, 0, 3) !== '250') {
    logLine('smtp: refused ' . trim($reply));
    return false;
  }
  return true;
}

function sendMail(string $to, string $subject, string $html, string $threadId = ''): bool
{
  $config = readConfig();
  if (empty($config['from'])) {
    return false;
  }
  if (getenv('CURSENDUS_OUTBOX')) {
    file_put_contents(getenv('CURSENDUS_OUTBOX') . '/' . microtime(true) . '-' . $to . '.html', "Subject: $subject\n\n" . $html);
    return true;
  }
  if (preg_match('/[^\x20-\x7E]/', $subject)) {
    $subject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
  }
  $domain = substr(strrchr($config['from'], '@'), 1);
  $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n"
    . 'From: Cursendus <' . $config['from'] . ">\r\nReply-To: " . $config['from'];
  if ($threadId !== '') {
    $headers .= "\r\nReferences: <cursendus-$threadId@$domain>";
  }
  $body = chunk_split(base64_encode($html));
  if (empty($config['host'])) {
    return mail($to, $subject, $body, $headers);
  }
  $headers .= "\r\nDate: " . date('r') . "\r\nMessage-ID: <" . bin2hex(random_bytes(8)) . "@$domain>";
  return smtpSend($config, $to, $subject, $headers, $body);
}

function sendGameMail(array $game, int $index, string $note = ''): bool
{
  return sendMail($game['players'][$index]['email'], 'Cursendus ⌘ ' . ucfirst($game['id']), mailHtml($game, $index, $note), $game['id']);
}
