<?php

function boardHtml(array $game, int $viewer): string {
  $overlays = cellOverlays($game, $viewer);
  $deadIndex = $game['winner'] === null ? -1 : 1 - $game['winner'];
  $feet = [];
  $deadCell = null;
  foreach ($game['players'] as $index => $player) {
    if ($index === $deadIndex) {
      $deadCell = $player['x'].','.$player['y'];
    } else {
      $feet[$player['x'].','.$player['y']] = $index;
    }
  }
  $letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
  $edge = function (string $side) use ($letters): string {
    $row = '<tr><td width="26"></td>';
    for ($x = 0; $x < BOARD_WIDTH; $x++) {
      $row .= '<td width="41" height="20"'.background('tabletab-'.$side.'.gif').css('label').'>'.$letters[$x].'</td>';
    }
    return $row.'<td width="26"></td></tr>';
  };

  $html = '<table border="0" cellspacing="0" cellpadding="0" align="center">'.$edge('north');
  for ($y = 0; $y < BOARD_HEIGHT; $y++) {
    $html .= '<tr><td width="26" height="30"'.background('tabletab-west.gif').css('label').'>'.($y + 1).'</td>';
    for ($x = 0; $x < BOARD_WIDTH; $x++) {
      $tile = $game['terrain'][$y][$x];
      $content = $overlays[$x.','.$y] ?? '';
      if ($deadCell === $x.','.$y) {
        $tile = 'damage';
        $content = '';
      }
      if (isset($feet[$x.','.$y])) {
        $content = spriteHalf(spriteFile($game, $feet[$x.','.$y]), true, damageOverlays($game, $feet[$x.','.$y]));
      } elseif (isset($feet[$x.','.($y + 1)])) {
        $content = spriteHalf(spriteFile($game, $feet[$x.','.($y + 1)]), false, damageOverlays($game, $feet[$x.','.($y + 1)]));
      }
      $html .= '<td width="40" height="30"'.background('terrain-'.$tile.'.gif').' style="padding:0;line-height:0;font-size:0">'.$content.'</td>';
    }
    $html .= '<td width="26" height="30"'.background('tabletab-east.gif').css('label').'>'.($y + 1).'</td></tr>';
  }
  return $html.$edge('south').'</table>';
}

function playerCardHtml(array $game, int $index, int $viewer): string {
  $player = $game['players'][$index];
  $isViewer = $index === $viewer;
  $hp = max(0, $player['hp']);
  $inventory = '';
  foreach (INVENTORY_ICONS as $item => $icon) {
    if ($player['inventory'][$item] > 0) {
      $picture = assetOr($icon, '') === '' ? '<span'.css('small').'>'.itemName($item).'</span>' : image($icon, 40, 30, itemName($item));
      $inventory .= '<td>'.$picture.'</td><td'.css('text').'>× '.$player['inventory'][$item].'</td>';
    }
  }
  $status = [];
  if ($player['frozen']) {
    $status[] = 'frozen: '.FROZEN_MOVES.' step next turn';
  }
  if ($player['slimy']) {
    $status[] = 'slimy: -'.BAT_BITE_STEP_DAMAGE.' HP per step next turn';
  }
  if ($isViewer && $player['memory'] !== '') {
    $status[] = 'spell memory: '.memory($player['memory']);
  }
  return '<td align="center" valign="top"'.css($isViewer ? 'card' : 'cardEnemy').'>'
  .image('hat-'.($index + 1).'-large.gif', 53, 47)
  .'<span'.css('playersnames', 'color:'.PLAYERS[$index]['color']).'>'.escape($player['name']).($isViewer ? ' (you)' : '').'</span><br>'
  .gaugeHtml($hp)
  .'<span'.css('text').'>'.$hp.' HP</span>'
  .'<table border="0" cellspacing="0" cellpadding="0" align="center"><tr>'.($inventory ?: '<td'.css('small').'>inventory empty</td>').'</tr></table>'
  .'<span'.css('small', 'color:#999').'>'.implode('<br>', $status).'</span></td>';
}

function memory(string $moves){
  $moveString = "";
  $length = strlen($moves);
  foreach (str_split($moves) as $i => $char) {
    $opacity = ($i + 2) / $length;
    $moveString .= '<span style="opacity:'.$opacity .';">'.strtr($char, ARROWS).'</span>';
  }
  return $moveString;
}

function orderExample(string $orders, bool $brackets=true): string {
  if ($brackets) {
    return '<span'. css('i') .'>&#91;&#8203;'.$orders.']</span>';
  }else{
    return '<span'. css('i') .'>**&#8203;'.$orders.'**</span>';
  }
}

function describeSpell(array $spell): string {
  if ($spell['effect'] === 'heal') {
    return 'restores '.$spell['power'].' HP to you';
  }
  if ($spell['effect'] === 'bat') {
    return 'lays an egg on the square next to you, toward the enemy. After '.count(EGG_IMAGES).' turns it becomes a bat that flies quickly. It dies on an obstacle or after contact with ennemy. After contact, it dies, and takes '.BAT_DAMAGE.' HP from the ennemy, then '.BAT_BITE_STEP_DAMAGE.' HP for each step of the enemy next turn. A Bat never harm its owner.';
  }
  return $spell['power'].' damage to the enemy'.(($spell['freeze'] ?? false) ? ', who is frozen' : '');
}

function spellWords(string $key, bool $firstWordOnly): array {
  $words = array_keys(array_filter(ACTION_WORDS, fn($word) => $word === $key));
  if ($firstWordOnly) {
    $words = array_slice($words, 0, 1);
  }
  return array_map(fn($word) => '<span '.css('i').'>'.escape($word).'</span>', $words);
}

function spellSource(string $key, array $spell, bool $short = false, bool $firstWordOnly = false): string {
  $words = spellWords($key, $firstWordOnly);
  $pattern = strtr($spell['pattern'], ARROWS);
  $hasFlower = in_array($key, FLOWER_ELEMENTS, true);
  if ($short) {
    $origin = $hasFlower ? 'flower or ' : '';
    return implode(', ', $words).'<br>'.$origin.$pattern;
  }
  $origin = $hasFlower ? 'a '.$key.' flower or the pattern' : 'the pattern';
  return 'word: '.implode(' or ', $words).' · from '.$origin.' '.$pattern;
}

function ruleList(array $items): string {
  $html = '<ul'.css('list').'>';
  foreach ($items as $item) {
    $html .= '<li'.css('li').'>'.$item.'</li>';
  }
  return $html.'</ul>';
}

function rulesHtml(): string {
  $general = [
    'Goal: bring the enemy to 0 HP.',
    'Turns alternate and there is no time limit: answer when you want.',
    'Each turn you write '.orderExample('moves action destination').': up to '.MOVES_PER_TURN.' steps, then at most one action, with a destination square for the actions that need one. Every part is optional but you need at least one. <br> Example:'. orderExample('ldu shock f3').' = move left, down, up, then basic attack to the square F3.',
    'Walking into the edge of the board wastes the step. Sorcerers cannot go above row '.(SKY_ROWS + 1).', the horizon.',
    MELEE_KILLS ? 'Face to face: if you walk into the enemy, he dies instantly. Never end your turn within '.MOVES_PER_TURN.' steps of him.' : 'You cannot walk into the enemy.',
    'Lanterns: each step leaves a lantern on the square you left. Stepping on an enemy lantern costs '.TRACE_DAMAGE.' HP, your own lanterns are harmless.',
    'Inventory: you can hold up to '.ITEM_MAX['fire'].' flowers or elixirs of each kind, and one obstacle and one bat.',
    'Frozen: a sorcerer hit by an Iceball can only walk '.FROZEN_MOVES.' step on his next turn.',
    'If it is not your turn, your reply is ignored and you get a reminder. If your orders cannot be read you get this mail again with a hint.',
    'Allow images in your mail client, the whole board is made of them.',
  ];
  $aimed = [
    '<b>Magic Shock</b> (word: <span '.css('i').'>shock</span>) is the basic attack, available every turn and uses nothing from the inventory. Its aim stays hidden from the enemy. It deals '.SHOCK_DAMAGE[0].'-'.SHOCK_DAMAGE[1].' HP on the square and '.round(SPLASH_RATIO * 100).'% on the squares directly next to it.',
    '<b>Obstacle</b> (word: <span '.css('i').'>obstacle</span>). You use it, you need one in inventory. To get one, touch an edge of the board (left, right, bottom, or the horizon line). Standing on an edge recharges it every '.EDGE_COOLDOWN.' turns. Its seed shows on the square for both players. Obstacles stay on the board ('.OBSTACLE_MAX.' at most, the oldest disappear). Anyone stepping on one, or having it planted under his feet, loses '.OBSTACLE_DAMAGE.' HP. Obstacles kill bats that are flying in them.',
  ];
  $spells = [
    '<b>Flowers</b>: they grow at random on the ground, from a bud to a sprout, then an hourglass, then a flower. Walk on it to get a spell. Walking on a flower that has not bloomed destroys it.',
    '<b>Spell patterns</b>: your last '.MEMORY_LENGTH.' steps are remembered from one turn to the next. When they end with a spell pattern, the lanterns forming the pattern glow for one turn. This works even if you only walk one step per turn. '.orderExample('rlr').' starts an elixir pattern.',
    'A spell, picked or called with a pattern, goes into your inventory. Use it later, or right away: '.orderExample('ld fire').' finishes the Fireball pattern, then casts it.',
  ];

  // Rules
  $html = '<p'.css('heading').'>Rules</p>';
  $html .= ruleList($general);
  // $html .= '<a '.css('toplink').' href="#top">▲</a>';

  // /Rules

  // Attacks
  $html .= '<p'.css('heading').' id="attacks">Attacks aimed at a square</p><p'.css('text').'>These attacks need a destination square, written after the action: '.orderExample('ddl shock F9').'. They land after the enemy has played, so he can dodge.</p>';
  $html .= ruleList($aimed);
  // $html .= '<a '.css('toplink').' href="#top">▲</a>';
  // /Attacks

  // Spells
  $html .= '<p'.css('heading').' id="spells">Spells</p><p'.css('text').'>Spells need a flower or a pattern. They take no destination square and never miss: '.orderExample('ld fire').' or '.orderExample('uul bat').'. You can use only one spell or attack per turn.</p>'.ruleList($spells);
  $html .= '<table '.css('spellstable').' border="0" cellspacing="0" cellpadding="4" align="center">';
  foreach (SPELLS as $key => $spell) {
  $html .= '<tr><td>'.image($spell['image'], 40, 30).'</td><td'.css('text').'><b>'.$spell['name'].'</b> '.describeSpell($spell).'<br><span'.css('small', 'color:#999').'>'.spellSource($key, $spell).'</span></td></tr>';
  }
  $html .= '</table>';
  // $html .= '<a '.css('toplink').' href="#top">▲</a>';
  // /Spells

  return $html ;
}

function howToPlayHtml(int $steps): string {
  return '<p'.css('heading').' id="how-to-play">How to play</p>'.ruleList([
    'Reply to this mail and keep the subject. At the very top of your reply, write your orders between square brackets or between double asterisks. Orders follows the principle '.orderExample('move action destination'),
    '<b>Move</b> steps: <span '.css('i').'>u</span> for “up ↑”, <span '.css('i').'>d</span> for “down ↓”, <span '.css('i').'>l</span> for “left ←”, <span '.css('i').'>r</span> for “right →”. You can write up to '.$steps.' steps for each turn. Moves chain into patterns: '.orderExample('uru').' goes up, right, up.',
    '<b>Action</b>: See “Spells” and “Attacks” titles for details.<ul>
    <li><span '.css('i').'>shock</span> requires a destination</li>
    <li><span '.css('i').'>obstacle</span> requires a destination and should be in inventory</li>
    <li><span '.css('i').'>fire</span> should be in inventory</li>
    <li><span '.css('i').'>ice</span> should be in inventory</li>
    <li><span '.css('i').'>bat</span> should be in inventory</li>
    <li><span '.css('i').'>elixir</span> should be in inventory</li></ul>',
    '<b>Destination</b>: should be a square like <span '.css('i').'>F9</span> (column letter, row number). A destination is needed only for <span '.css('i').'>shock</span> and <span '.css('i').'>obstacle</span>.',
    'Only orders go inside the brackets. Write nothing else in them.',
    'Examples: '.orderExample('ddl shock F9').' or '.orderExample('ddl shock F9', false). ','.orderExample('uul bat').', '.orderExample('lr obstacle A2').', '.orderExample('rrr shock A9').', '.orderExample('ld fire').'.',
  ]);
  // .'<a '.css('toplink').' href="#top">▲</a>';
}

function incomingHtml(array $game, int $viewer): string {
  $lines = [];
  foreach ($game['players'] as $index => $player) {
    $pending = $player['pending'];
    if ($pending === null || ($pending['action'] === 'shock' && $index !== $viewer)) {
      continue;
    }
    $what = $pending['action'] === 'shock' ? 'Magic Shock' : 'obstacle';
    $lines[] = ($index === $viewer ? 'Your ' : escape($player['name'])."'s ").$what.' will land on '.squareName($pending['x'], $pending['y']).' after the next turn.';
  }
  return $lines ? '<p'.css('alert').'>'.implode('<br>', $lines).'</p>' : '';
}

function mailHtml(array $game, int $viewer, string $note = ''): string {
  $player = $game['players'][$viewer];
  $enemy = $game['players'][1 - $viewer];
  $yourTurn = $game['winner'] === null && $game['current'] === $viewer;
  $slug = PLAYERS[$viewer]['slug'];
  $separator = '<p '.css('separator').' >'.image('separator.gif', 300, 20).'</p>';

  $html = '<html><body bgcolor="#000"'.css('page').'><table width="100%" bgcolor="#000" cellspacing="0" cellpadding="10"><tr><td align="center"'.css('text').'><table width="600" cellspacing="0" cellpadding="0"><tr><td align="center"'.css('text').'>';
  if ($game['turn'] != 1) {
    $html .= image('logo-min.gif', 137, 77, 'Cursendus');
  }
  if ($note !== '') {
    $html .= '<p'.css('note').'><b>'.$note.'</b></p>';
  }
  if ($game['winner'] !== null) {
    $won = $game['winner'] === $viewer;
    $html .= '<p>'.image($slug.($won ? '-victory' : '-defeat').'.gif', 600, 196, $won ? 'You win!' : 'You lose.').'</p>';
  } elseif ($game['turn'] === 1) {
    $html .= '<p>'.image('startcreen-'.$slug.'.png', 600, 500, $player['name']).'</p><p>You are invited to a sorcerer duel. <br> You are '.escape($player['name']).' and you face '.escape($enemy['name']).' ('.$game['players'][0]['email'].').</p>';
  }
  $status = $game['winner'] !== null ? 'game over' : ($yourTurn ? 'your move' : 'waiting for '.escape($enemy['name']));
  $html .= '<p id="top"'.css('title').'>Turn '.$game['turn'].' ‧ '.$status.'</p>'.incomingHtml($game, $viewer);
  $html .= boardHtml($game, $viewer);
  $html .= '<table cellspacing="10" align="center"><tr>'.playerCardHtml($game, $viewer, $viewer).playerCardHtml($game, 1 - $viewer, $viewer).'</tr></table>';
  if ($game['log']) {
    $html .= '<p'.css('small', 'color:#999').'>'.implode('<br>', array_map('escape', array_reverse($game['log']))).'</p>';
  }
  $html .= $separator;
  // $html .= '<p'.css('nav').'><a '.css('navlink').' href="#how-to-play">How to play</a>
  // <a '.css('navlink').' href="#rules">Rules</a>
  // <a '.css('navlink').' href="#spells">Spells</a>
  // <a '.css('navlink').' href="#attacks">Attacks</a>
  // </p>';

  // Reminder
  if ($game['turn'] != 1) {
    $html .= '<p '.css('remindertitle').'>MEMO</p><table'.css('box', 'width:100%;').'><tbody><tr>';
    foreach (SPELLS as $key => $spell) {
      $html .= '<td '.css("remindercol").'>';
      $html .= image($spell['image'], 40, 30,'','margin-bottom:5px;').'<span'.css('small', 'color:#ccc; line-height:1.5;').'>'.spellSource($key, $spell, true, true).'</span>';
      $html .= '</td>';
    }
    $html .= '</tr></tbody></table><br>';
  }
  // /Reminder

  if ($yourTurn) {
    $html .= '<div'.css('box').'>'.howToPlayHtml($player['frozen'] ? FROZEN_MOVES : MOVES_PER_TURN).'</div><br>';
  }
  $html .= '<div'.css('box').' id="rules">'.rulesHtml().'</div>';
  $html .= '<p'.css('footer').'>';
  $html .=  $game['players'][1]['email'].' V.S. '.$game['players'][0]['email'].'<br>';
  $html .= '<a href="'.escape(siteUrl().'?g='.$game['id'].'&t='.$player['token']).'"'.css('link').'>View in browser</a> · <a href="'.escape(siteUrl()).'"'.css('link').'>Start a new game</a> <br> ';
  $html .=  '<br>  To stop receiving those emails, just stop playing.  <br>' ;
  $html .=  ' ref '.$game['id'].'.'.$player['token']  ;
  $html .= '</p>';
  return $html.'</td></tr></table></td></tr></table></body></html>';
}

function css(string $name, string $extra = '', bool $raw=false): string {
  if ($raw) {
    return ' <style>'.STYLES[$name].'</style>';
  }else{
    return ' style="'.STYLES[$name].($extra !== '' ? ';'.$extra : '').'"';
  }
}

function assetUrl(string $file): string {
  return siteUrl().'public/'.$file;
}

function assetOr(string $file, string $fallback): string {
  return is_file('public/'.$file) ? $file : $fallback;
}

function image(string $file, int $width = 0, int $height = 0, string $alt = '', string $extraStyle = ''): string {
  $size = $width ? ' width="'.$width.'" height="'.$height.'"' : '';
  return '<img src="'.assetUrl($file).'"'.$size.' alt="'.escape($alt).'" style="display:block;margin:0 auto;border:0;'.$extraStyle.'">';
}

function background(string $file): string {
  return ' background="'.assetUrl($file).'"';
}

function gaugeHtml(int $hp): string {
  static $sizes = null;
  $sizes = $sizes ?? [getimagesize('public/gauge-bg-center.png')[1], getimagesize('public/gauge-life-center-stop.png')[0]];
  [$height, $stopWidth] = $sizes;
  $fill = '';
  if ($hp > 0) {
    $width = max(0, (int) round($hp * 200 / MAX_HP) - $stopWidth);
    $fill = '<table border="0" cellspacing="0" cellpadding="0"><tr><td width="'.$width.'" height="'.$height.'"'.background('gauge-life-center.png').'></td><td>'.image('gauge-life-center-stop.png').'</td></tr></table>';
  }
  return '<table border="0" cellspacing="0" cellpadding="0" align="center"><tr><td>'.image('gauge-bg-left.png').'</td><td width="200" height="'.$height.'" valign="top"'.background('gauge-bg-center.png').'>'.$fill.'</td><td>'.image('gauge-bg-right.png').'</td></tr></table>';
}

function traceImage(int $playerIndex, int $age, bool $justCast): string {
  $number = $playerIndex + 1;
  $plain = 'trace-'.$number.'.gif';
  if ($justCast) {
    return assetOr('trace-done-'.$number.'.gif', $plain);
  }
  $grade = 0;
  foreach (TRACE_FADE_AT as $step => $fromAge) {
    if ($age >= $fromAge) {
      $grade = $step + 1;
    }
  }
  return $grade ? assetOr('trace-old-'.'abc'[$grade - 1].'-'.$number.'.gif', $plain) : $plain;
}

function cellOverlays(array $game, int $viewer): array{
  $overlays = [];
  foreach ($game['players'] as $index => $player) {
    $count = count($player['trace']);
    $cast = [];
    foreach ($player['castTrace'] as [$x, $y]) {
      $cast[$x.','.$y] = true;
    }
    foreach ($player['trace'] as $position => [$x, $y]) {
      $overlays[$x.','.$y] = image(traceImage($index, $count - 1 - $position, isset($cast[$x.','.$y])), 40, 30);
    }
  }
  foreach ($game['flowers'] as $flower) {
    $file = sprintf(FLOWER_STAGE_IMAGES[flowerStage($game, $flower)], $flower['element']);
    $overlays[$flower['x'].','.$flower['y']] = image($file, 40, 30);
  }
  foreach ($game['obstacles'] as [$x, $y]) {
    $overlays[$x.','.$y] = image(OBSTACLE_IMAGE, 40, 30);
  }
  foreach ($game['eggs'] as $egg) {
    $overlays[$egg['x'].','.$egg['y']] = image(EGG_IMAGES[eggStage($game, $egg)], 40, 30);
  }
  foreach ($game['bats'] as $bat) {
    $overlays[$bat['x'].','.$bat['y']] = image(SPELLS['bat']['image'], 40, 30);
  }
  foreach ($game['terrainDamage'] ?? [] as [$x, $y]) {
    $overlays[$x.','.$y] = image(TERRAIN_DAMAGE_IMAGE, 40, 30);
  }
  foreach ($game['players'] as $index => $player) {
    $pending = $player['pending'];
    if ($pending !== null && ($pending['action'] === 'obstacle' || $index === $viewer)) {
      $file = $pending['action'] === 'obstacle' ? OBSTACLE_IMAGE : SHOCK_IMAGE;
      $overlays[$pending['x'].','.$pending['y']] = image($file, 40, 30);
    }
  }
  return $overlays;
}

function spriteHalf(string $file, bool $bottom, array $overlays = []): string {
  $layers = image($file, 40, 60, '', $bottom ? 'margin-top:-30px' : '');
  foreach ($overlays as $overlay) {
    $layers .= image($overlay, 40, 60, '', 'margin-top:-60px');
  }
  return '<div style="width:40px;height:30px;overflow:hidden">'.$layers.'</div>';
}

function spriteFile(array $game, int $index): string {
  $me = $game['players'][$index];
  $facing = $me['facing'] ?? ($index === 1 ? 'l' : 'r');
  return 'sorcerer-'.($index + 1).($facing === 'l' ? '-w' : '').'.gif';
}

function damageOverlays(array $game, int $index): array{
  $player = $game['players'][$index];
  $files = [];
  foreach ($player['hit'] ?? [] as $kind) {
    $files[] = $kind === 'pain'
      ? sprintf(PAIN_IMAGE, $index + 1, ($player['facing'] ?? 'r') === 'l' ? 'w' : 'e')
      : sprintf(DAMAGE_IMAGE, $kind);
  }
  return array_values(array_filter(array_map(fn($file) => assetOr($file, ''), $files)));
}
