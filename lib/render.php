<?php
function css(string $name, string $extra = ''): string
{
  return ' style="' . STYLES[$name] . ($extra !== '' ? ';' . $extra : '') . '"';
}

function assetUrl(string $file): string
{
  return siteUrl() . 'public/' . $file;
}

function assetOr(string $file, string $fallback): string
{
  return is_file('public/' . $file) ? $file : $fallback;
}

function image(string $file, int $width = 0, int $height = 0, string $alt = '', string $extraStyle = ''): string
{
  $size = $width ? ' width="' . $width . '" height="' . $height . '"' : '';
  return '<img src="' . assetUrl($file) . '"' . $size . ' alt="' . escape($alt) . '" style="display:block;margin:0 auto;border:0;' . $extraStyle . '">';
}

function background(string $file): string
{
  return ' background="' . assetUrl($file) . '"';
}

function gaugeHtml(int $hp): string
{
  static $sizes = null;
  $sizes = $sizes ?? [getimagesize('public/gauge-bg-center.png')[1], getimagesize('public/gauge-life-center-stop.png')[0]];
  [$height, $stopWidth] = $sizes;
  $fill = '';
  if ($hp > 0) {
    $width = max(0, (int) round($hp * 200 / MAX_HP) - $stopWidth);
    $fill = '<table border="0" cellspacing="0" cellpadding="0"><tr><td width="' . $width . '" height="' . $height . '"' . background('gauge-life-center.png') . '></td><td>' . image('gauge-life-center-stop.png') . '</td></tr></table>';
  }
  return '<table border="0" cellspacing="0" cellpadding="0" align="center"><tr><td>' . image('gauge-bg-left.png') . '</td><td width="200" height="' . $height . '" valign="top"' . background('gauge-bg-center.png') . '>' . $fill . '</td><td>' . image('gauge-bg-right.png') . '</td></tr></table>';
}

function traceImage(int $playerIndex, int $age, bool $justCast): string
{
  $number = $playerIndex + 1;
  $plain = 'trace-' . $number . '.gif';
  if ($justCast) {
    return assetOr('trace-done-' . $number . '.gif', $plain);
  }
  $grade = 0;
  foreach (TRACE_FADE_AT as $step => $fromAge) {
    if ($age >= $fromAge) {
      $grade = $step + 1;
    }
  }
  return $grade ? assetOr('trace-old-' . 'abc'[$grade - 1] . '-' . $number . '.gif', $plain) : $plain;
}

function cellOverlays(array $game, int $viewer): array
{
  $overlays = [];
  foreach ($game['players'] as $index => $player) {
    $count = count($player['trace']);
    $cast = [];
    foreach ($player['castTrace'] as [$x, $y]) {
      $cast[$x . ',' . $y] = true;
    }
    foreach ($player['trace'] as $position => [$x, $y]) {
      $overlays[$x . ',' . $y] = image(traceImage($index, $count - 1 - $position, isset($cast[$x . ',' . $y])), 40, 30);
    }
  }
  foreach ($game['flowers'] as $flower) {
    $file = sprintf(FLOWER_STAGE_IMAGES[flowerStage($game, $flower)], $flower['element']);
    $overlays[$flower['x'] . ',' . $flower['y']] = image($file, 40, 30);
  }
  foreach ($game['obstacles'] as [$x, $y]) {
    $overlays[$x . ',' . $y] = image(OBSTACLE_IMAGE, 40, 30);
  }
  foreach ($game['eggs'] as $egg) {
    $overlays[$egg['x'] . ',' . $egg['y']] = image(EGG_IMAGES[eggStage($game, $egg)], 40, 30);
  }
  foreach ($game['bats'] as $bat) {
    $overlays[$bat['x'] . ',' . $bat['y']] = image(SPELLS['bat']['image'], 40, 30);
  }
  foreach ($game['terrainDamage'] ?? [] as [$x, $y]) {
    $overlays[$x . ',' . $y] = image(TERRAIN_DAMAGE_IMAGE, 40, 30);
  }
  foreach ($game['players'] as $index => $player) {
    $pending = $player['pending'];
    if ($pending !== null && ($pending['action'] === 'obstacle' || $index === $viewer)) {
      $file = $pending['action'] === 'obstacle' ? OBSTACLE_IMAGE : SHOCK_IMAGE;
      $overlays[$pending['x'] . ',' . $pending['y']] = image($file, 40, 30);
    }
  }
  return $overlays;
}

function spriteHalf(string $file, bool $bottom, array $overlays = []): string
{
  $layers = image($file, 40, 60, '', $bottom ? 'margin-top:-30px' : '');
  foreach ($overlays as $overlay) {
    $layers .= image($overlay, 40, 60, '', 'margin-top:-60px');
  }
  return '<div style="width:40px;height:30px;overflow:hidden">' . $layers . '</div>';
}

function spriteFile(array $game, int $index): string
{
  $me = $game['players'][$index];
  $facing = $me['facing'] ?? ($index === 1 ? 'l' : 'r');
  return 'sorcerer-' . ($index + 1) . ($facing === 'l' ? '-w' : '') . '.gif';
}

function damageOverlays(array $game, int $index): array
{
  $player = $game['players'][$index];
  $files = [];
  foreach ($player['hit'] ?? [] as $kind) {
    $files[] = $kind === 'pain'
      ? sprintf(PAIN_IMAGE, $index + 1, ($player['facing'] ?? 'r') === 'l' ? 'w' : 'e')
      : sprintf(DAMAGE_IMAGE, $kind);
  }
  return array_values(array_filter(array_map(fn($file) => assetOr($file, ''), $files)));
}

function boardHtml(array $game, int $viewer): string
{
  $overlays = cellOverlays($game, $viewer);
  $deadIndex = $game['winner'] === null ? -1 : 1 - $game['winner'];
  $feet = [];
  $deadCell = null;
  foreach ($game['players'] as $index => $player) {
    if ($index === $deadIndex) {
      $deadCell = $player['x'] . ',' . $player['y'];
    } else {
      $feet[$player['x'] . ',' . $player['y']] = $index;
    }
  }
  $letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
  $edge = function (string $side) use ($letters): string {
    $row = '<tr><td width="26"></td>';
    for ($x = 0; $x < BOARD_WIDTH; $x++) {
      $row .= '<td width="41" height="20"' . background('tabletab-' . $side . '.gif') . css('label') . '>' . $letters[$x] . '</td>';
    }
    return $row . '<td width="26"></td></tr>';
  };

  $html = '<table border="0" cellspacing="0" cellpadding="0" align="center">' . $edge('north');
  for ($y = 0; $y < BOARD_HEIGHT; $y++) {
    $html .= '<tr><td width="26" height="30"' . background('tabletab-west.gif') . css('label') . '>' . ($y + 1) . '</td>';
    for ($x = 0; $x < BOARD_WIDTH; $x++) {
      $tile = $game['terrain'][$y][$x];
      $content = $overlays[$x . ',' . $y] ?? '';
      if ($deadCell === $x . ',' . $y) {
        $tile = 'ground-damage';
        $content = '';
      }
      if (isset($feet[$x . ',' . $y])) {
        $content = spriteHalf(spriteFile($game, $feet[$x . ',' . $y]), true, damageOverlays($game, $feet[$x . ',' . $y]));
      } elseif (isset($feet[$x . ',' . ($y + 1)])) {
        $content = spriteHalf(spriteFile($game, $feet[$x . ',' . ($y + 1)]), false, damageOverlays($game, $feet[$x . ',' . ($y + 1)]));
      }
      $html .= '<td width="40" height="30"' . background('terrain-' . $tile . '.gif') . ' style="padding:0;line-height:0;font-size:0">' . $content . '</td>';
    }
    $html .= '<td width="26" height="30"' . background('tabletab-east.gif') . css('label') . '>' . ($y + 1) . '</td></tr>';
  }
  return $html . $edge('south') . '</table>';
}

function playerCardHtml(array $game, int $index, int $viewer): string
{
  $player = $game['players'][$index];
  $isViewer = $index === $viewer;
  $hp = max(0, $player['hp']);
  $inventory = '';
  foreach (INVENTORY_ICONS as $item => $icon) {
    if ($player['inventory'][$item] > 0) {
      $picture = assetOr($icon, '') === '' ? '<span' . css('small') . '>' . itemName($item) . '</span>' : image($icon, 40, 30, itemName($item));
      $inventory .= '<td>' . $picture . '</td><td' . css('text') . '>× ' . $player['inventory'][$item] . '</td>';
    }
  }
  $status = [];
  if ($player['frozen']) {
    $status[] = 'frozen: ' . FROZEN_MOVES . ' step next turn';
  }
  if ($player['slimy']) {
    $status[] = 'slimy: -' . BAT_BITE_STEP_DAMAGE . ' HP per step next turn';
  }
  if ($isViewer && $player['memory'] !== '') {
    $status[] = 'spell memory: ' . strtr($player['memory'], ARROWS);
  }
  return '<td align="center" valign="top"' . css($isViewer ? 'card' : 'cardEnemy') . '>'
    . image('hat-' . ($index + 1) . '-large.gif', 53, 47)
    . '<span' . css('playersnames', 'color:' . PLAYERS[$index]['color']) . '>' . escape($player['name']) . ($isViewer ? ' (you)' : '') . '</span><br>'
    . gaugeHtml($hp)
    . '<span' . css('text') . '>' . $hp . ' HP</span>'
    . '<table border="0" cellspacing="0" cellpadding="0" align="center"><tr>' . ($inventory ?: '<td' . css('small') . '>inventory empty</td>') . '</tr></table>'
    . '<span' . css('small', 'color:#999') . '>' . escape(implode(' <br> ', $status)) . '</span></td>';
}

function orderExample(string $orders): string
{
  return '&#91;&#8203;' . $orders . ']';
}

function describeSpell(array $spell): string
{
  if ($spell['effect'] === 'heal') {
    return 'restores ' . $spell['power'] . ' HP to you';
  }
  if ($spell['effect'] === 'bat') {
    return 'lays an egg on the square next to you, toward the enemy. After ' . count(EGG_IMAGES) . ' turns it hatches into a bat that flies ' . BAT_STEPS . ' squares after each turn straight at the enemy, and dies on an obstacle. On contact it disappears: ' . BAT_DAMAGE . ' HP, then ' . BAT_BITE_STEP_DAMAGE . ' HP for each step of the enemy next turn. It crosses its summoner without harm';
  }
  return $spell['power'] . ' damage to the enemy' . (($spell['freeze'] ?? false) ? ', who is frozen' : '');
}

function spellSource(string $key, array $spell): string
{
  $words = implode(', ', array_keys(array_filter(ACTION_WORDS, fn($word) => $word === $key)));
  $from = in_array($key, FLOWER_ELEMENTS, true) ? 'a ' . $key . ' flower or the pattern' : 'the pattern';
  return 'word: ' . $words . ' · from ' . $from . ' ' . strtr($spell['pattern'], ARROWS);
}

function ruleList(array $items): string
{
  $html = '<ul' . css('list') . '>';
  foreach ($items as $item) {
    $html .= '<li' . css('li') . '>' . $item . '</li>';
  }
  return $html . '</ul>';
}

function rulesHtml(): string
{
  $general = [
    'Goal: bring the enemy to 0 HP. Both sorcerers start with ' . MAX_HP . ' HP.',
    'Turns alternate and there is no time limit: answer when you want.',
    'Each turn you write ' . orderExample('moves action destination') . ': up to ' . MOVES_PER_TURN . ' steps, then at most one action, with a destination square for the actions that need one. Every part is optional but you need at least one.',
    'Walking into the edge of the board wastes the step. Sorcerers cannot go above row ' . (SKY_ROWS + 1) . ', the horizon: higher is the sky.',
    'A sorcerer faces the way he last walked left or right. Walking up or down keeps his direction.',
    'A sorcerer who takes damage shows the effect of what hit him until his next turn.',
    MELEE_KILLS ? 'Face to face: if you walk into the enemy, he dies instantly. Never end your turn within ' . MOVES_PER_TURN . ' steps of him.' : 'You cannot walk into the enemy.',
    'Lanterns: each step leaves a lantern on the square you left. The last ' . TRACE_LENGTH . ' are kept and they fade with age. Stepping on an enemy lantern costs ' . TRACE_DAMAGE . ' HP, your own lanterns are harmless.',
    'Inventory: you can hold up to ' . ITEM_MAX['fire'] . ' flowers or elixirs of each kind, and one obstacle and one bat. Your items are listed under your name.',
    'Frozen: a sorcerer hit by an Iceball can only walk ' . FROZEN_MOVES . ' step on his next turn.',
    'If it is not your turn, your reply is ignored and you get a reminder. If your orders cannot be read you get this mail again with a hint.',
    'Allow images in your mail client, the whole board is made of them.',
  ];
  $aimed = [
    '<b>Magic Shock</b> (word: shock) is available every turn and uses nothing from the inventory. Its aim stays hidden from the enemy. It deals ' . SHOCK_DAMAGE[0] . '-' . SHOCK_DAMAGE[1] . ' HP on the square and ' . round(SPLASH_RATIO * 100) . '% on the squares directly next to it.',
    '<b>Obstacle</b> (word: obstacle) comes from the inventory. You win one by touching an edge of the board (left, right, bottom, or row ' . (SKY_ROWS + 1) . ' on top). Standing on an edge recharges it every ' . EDGE_COOLDOWN . ' turns. Its seed shows on the square for both players. Obstacles stay on the board (' . OBSTACLE_MAX . ' at most, the oldest disappear). Anyone stepping on one, or having it planted under his feet, loses ' . OBSTACLE_DAMAGE . ' HP.',
  ];
  $spells = [
    'Walk on a flower in bloom: they grow at random on the ground, from a bud to a sprout, then an hourglass, then a flower, one stage every ' . FLOWER_STAGE_TURNS . ' turns. Walking on a flower that has not bloomed destroys it.',
    'Spell patterns: your last ' . MEMORY_LENGTH . ' steps are remembered from one turn to the next. When they end with a spell pattern, the lanterns of the pattern glow for one turn. This works even if you only walk one step per turn.',
    'A spell is not cast by itself: it goes into your inventory. Use it later, or right away: ' . orderExample('ld fire') . ' finishes the Fireball pattern, then casts it.',
  ];
  $html = ruleList($general);
  $html .= '<p' . css('heading') . '>Attacks aimed at a square</p><p' . css('text') . '>These attacks need a destination square, written after the action: ' . orderExample('ddl shock F9') . '. They land after the enemy has played, so he can dodge.</p>' . ruleList($aimed);
  $html .= '<p' . css('heading') . '>Spells</p><p' . css('text') . '>Spells need a flower or a pattern. They take no destination square and never miss: ' . orderExample('ld fire') . ' or ' . orderExample('uul bat') . '. You can use only one spell or attack per turn.</p>' . ruleList($spells);
  $html .= '<table ' . css('spellstable') . ' border="0" cellspacing="0" cellpadding="4" align="center">';
  foreach (SPELLS as $key => $spell) {
    $html .= '<tr><td>' . image($spell['image'], 40, 30) . '</td><td' . css('text') . '><b>' . $spell['name'] . '</b> ' . describeSpell($spell) . '<br><span' . css('small', 'color:#999') . '>' . spellSource($key, $spell) . '</span></td></tr>';
  }
  return $html . '</table>';
}

function howToPlayHtml(int $steps): string
{
  return '<p' . css('heading') . '>How to play</p>' . ruleList([
    'Reply to this mail and keep the subject. At the very top of your reply, write your orders between square brackets or between double asterisks: ' . orderExample('ddl shock F9') . ' or **&#8203;ddl shock F9**.',
    'Steps: “u” for “up ↑”, “d” for “down ↓”, “l” for “left ←”, “r” for “right →”. You can write up to ' . $steps . ' steps for each turn.',
    'Action: “shock” or “obstacle”, followed by a square like F9 (column letter, row number). Or “fire”, “ice”, “elixir” or “bat”, without a square, when the item is in your inventory.',
    'Examples: ' . orderExample('uul bat') . ' · ' . orderExample('lr obstacle A2') . ' · ' . orderExample('rrr shock A9') . ' · ' . orderExample('ld fire') . '.',
    'Moves chain into patterns: ' . orderExample('uru') . ' goes up, right, up. It looks like an elixir is being planned!',
    'Only orders go inside the brackets. Write nothing else in them.',
  ]);
}

function incomingHtml(array $game, int $viewer): string
{
  $lines = [];
  foreach ($game['players'] as $index => $player) {
    $pending = $player['pending'];
    if ($pending === null || ($pending['action'] === 'shock' && $index !== $viewer)) {
      continue;
    }
    $what = $pending['action'] === 'shock' ? 'Magic Shock' : 'obstacle';
    $lines[] = ($index === $viewer ? 'Your ' : escape($player['name']) . "'s ") . $what . ' will land on ' . squareName($pending['x'], $pending['y']) . ' after the next turn.';
  }
  return $lines ? '<p' . css('alert') . '>' . implode('<br>', $lines) . '</p>' : '';
}

function mailHtml(array $game, int $viewer, string $note = ''): string
{
  $player = $game['players'][$viewer];
  $enemy = $game['players'][1 - $viewer];
  $yourTurn = $game['winner'] === null && $game['current'] === $viewer;
  $slug = PLAYERS[$viewer]['slug'];
  $separator = '<p ' . css('separator') . ' >' . image('separator.gif', 300, 20) . '</p>';

  $html = '<html><body bgcolor="#000"' . css('page') . '><table width="100%" bgcolor="#000" cellspacing="0" cellpadding="10"><tr><td align="center"' . css('text') . '><table width="600" cellspacing="0" cellpadding="0"><tr><td align="center"' . css('text') . '>';
  $html .= image('logo-min.gif', 137, 77, 'Cursendus');
  if ($note !== '') {
    $html .= '<p' . css('note') . '><b>' . $note . '</b></p>';
  }
  if ($game['winner'] !== null) {
    $won = $game['winner'] === $viewer;
    $html .= '<p>' . image($slug . ($won ? '-victory' : '-defeat') . '.gif', 600, 196, $won ? 'You win!' : 'You lose.') . '</p>';
  } elseif ($game['turn'] === 1) {
    $html .= '<p>' . image('startcreen-' . $slug . '.png', 600, 500, $player['name']) . '</p><p>You are invited to a sorcerer duel. You are ' . escape($player['name']) . ' and you face ' . escape($enemy['name']) . '.</p>';
  }
  $status = $game['winner'] !== null ? 'game over' : ($yourTurn ? 'your move' : 'waiting for ' . escape($enemy['name']));
  $html .= '<p' . css('title') . '>Turn ' . $game['turn'] . ' - ' . $status . '</p>' . incomingHtml($game, $viewer);
  $html .= boardHtml($game, $viewer);
  $html .= '<table cellspacing="10" align="center"><tr>' . playerCardHtml($game, $viewer, $viewer) . playerCardHtml($game, 1 - $viewer, $viewer) . '</tr></table>';
  if ($game['log']) {
    $html .= '<p' . css('small', 'color:#999') . '>' . implode('<br>', array_map('escape', array_reverse($game['log']))) . '</p>';
  }
  $html .= $separator;
  if ($yourTurn) {
    $html .= '<div' . css('box') . '>' . howToPlayHtml($player['frozen'] ? FROZEN_MOVES : MOVES_PER_TURN) . '</div><br>';
  }
  $html .= '<div' . css('box') . '><p' . css('heading') . '>Rules</p>' . rulesHtml() . '</div>';
  $html .= '<p' . css('footer') . '>';
  $html .=  $game['players'][1]['email'] . ' V.S. ' . $game['players'][0]['email'] . '<br>';
  $html .= '<a href="' . escape(siteUrl() . '?g=' . $game['id'] . '&t=' . $player['token']) . '"' . css('link') . '>View in browser</a> · <a href="' . escape(siteUrl()) . '"' . css('link') . '>Start a new game</a> <br> ';
  $html .=  '<br>  To stop receiving those emails, just stop playing.  <br>' ;
  $html .=  ' ref ' . $game['id'] . '.' . $player['token']  ;
  $html .= '</p>';
  return $html . '</td></tr></table></td></tr></table></body></html>';
}
