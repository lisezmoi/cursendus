<?php
function escape(string $text): string {
  return htmlspecialchars($text, ENT_QUOTES);
}

function readData(string $file): array {
  if (!is_file($file)) {
    return [];
  }
  return json_decode(substr(file_get_contents($file), strlen(DATA_HEADER)), true) ?: [];
}

function writeData(string $file, array $data): void {
  if (!is_dir(dirname($file))) {
    mkdir(dirname($file), 0700, true);
  }
  file_put_contents($file, DATA_HEADER . json_encode($data), LOCK_EX);
}

function readConfig(): array {
  return readData(DATA_DIR . 'config.php');
}

function loadGame(string $id): ?array {
  $id = preg_replace('/[^a-z]/', '', strtolower($id));
  $game = readData(DATA_DIR . 'games/' . $id . '.php');
  return $game ?: null;
}

function saveGame(array $game): void {
  writeData(DATA_DIR . 'games/' . $game['id'] . '.php', $game);
}

function logLine(string $text): void {
  if (PHP_SAPI === 'cli') {
    echo $text . "\n";
  }
  $file = DATA_DIR . 'log.php';
  if (!is_file($file)) {
    if (!is_dir(DATA_DIR)) {
      mkdir(DATA_DIR, 0700, true);
    }
    file_put_contents($file, DATA_HEADER);
  }
  file_put_contents($file, date('c') . ' ' . $text . "\n", FILE_APPEND);
}

function autoSiteUrl(): string {
  if (!isset($_SERVER['HTTP_HOST'])) {
    return '';
  }
  $scheme = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
  return $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/';
}

function siteUrl(): string {
  $configured = readConfig()['url'] ?? '';
  return $configured === '' ? autoSiteUrl() : rtrim($configured, '/') . '/';
}
