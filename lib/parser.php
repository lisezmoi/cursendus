<?php
function parseTarget(string $token): ?array
{
  $letters = substr('abcdefghijklmnopqrstuvwxyz', 0, BOARD_WIDTH);
  $column = $row = null;
  if (preg_match('/^([' . $letters . '])(\d{1,2})$/', $token, $m)) {
    [$column, $row] = [$m[1], (int) $m[2]];
  } elseif (preg_match('/^(\d{1,2})([' . $letters . '])$/', $token, $m)) {
    [$column, $row] = [$m[2], (int) $m[1]];
  }
  if ($column === null || $row < 1 || $row > BOARD_HEIGHT) {
    return null;
  }
  return [ord($column) - 97, $row - 1];
}

function parseOrders(string $text): ?array
{
  $moves = '';
  $actions = [];
  $target = null;
  foreach (preg_split('/[\s,;]+/u', mb_strtolower(trim($text))) as $token) {
    if ($token === '') {
      continue;
    }
    if (isset(DIRECTION_WORDS[$token])) {
      $moves .= DIRECTION_WORDS[$token];
      continue;
    }
    if (isset(ACTION_WORDS[$token])) {
      $actions[] = ACTION_WORDS[$token];
      continue;
    }
    $square = parseTarget($token);
    if ($square !== null) {
      $target = $square;
      continue;
    }
    $letters = mb_str_split($token);
    foreach ($letters as $letter) {
      if (!isset(DIRECTION_WORDS[$letter])) {
        return null;
      }
    }
    foreach ($letters as $letter) {
      $moves .= DIRECTION_WORDS[$letter];
    }
  }
  if ($target !== null && !$actions) {
    $actions[] = 'shock';
  }
  return ($moves !== '' || $actions || $target !== null) ? ['moves' => $moves, 'actions' => $actions, 'target' => $target] : null;
}

function ordersProblem(array $orders): ?string
{
  $action = $orders['actions'][0] ?? null;
  if (count($orders['actions']) > 1) {
    return 'Only one action per turn: shock, obstacle, fire, ice, elixir or bat.';
  }
  if (in_array($action, AIMED_ACTIONS, true) && $orders['target'] === null) {
    return 'The ' . $action . ' needs a destination square, like ' . orderExample('uul ' . $action . ' F4') . '.';
  }
  if ($action !== null && !in_array($action, AIMED_ACTIONS, true) && $orders['target'] !== null) {
    return 'Spells take no destination square, they never miss: ' . orderExample('uul ' . $action) . '.';
  }
  return null;
}

function findOrders(string $text): ?array
{
  $text = preg_replace('/^\s*>.*$/m', '', $text);
  preg_match_all('/\[([^\]]{0,60})\]|\*\*([^*]{1,60})\*\*/u', $text, $groups, PREG_SET_ORDER);
  foreach ($groups as $group) {
    $content = ($group[2] ?? '') !== '' ? $group[2] : $group[1];
    $orders = parseOrders($content);
    if ($orders !== null) {
      return $orders;
    }
  }
  return null;
}

function parseReply(string $text): ?array
{
  $quoteStart = '/^\s*(On .{0,200}?wrote:|Le .{0,200}?a [ée]crit ?:|-{2,}\s*(Original|Message)|From:|De ?:)/imsu';
  $top = preg_split($quoteStart, $text)[0];
  return findOrders($top) ?? findOrders($text);
}
