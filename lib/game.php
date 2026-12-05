<?php
function distance(int $x1, int $y1, int $x2, int $y2): int
{
  return abs($x1 - $x2) + abs($y1 - $y2);
}

function squareName(int $x, int $y): string {
  return chr(65 + $x) . ($y + 1);
}

function onBoard(int $x, int $y): bool {
  return $x >= 0 && $x < BOARD_WIDTH && $y >= SKY_ROWS && $y < BOARD_HEIGHT;
}

function onEdge(int $x, int $y): bool {
  return $x === 0 || $x === BOARD_WIDTH - 1 || $y === SKY_ROWS || $y === BOARD_HEIGHT - 1;
}

function itemName(string $item): string {
  return SPELLS[$item]['name'] ?? ucfirst($item);
}

function addLog(array &$game, string $text): void {
  $game['log'][] = $game['turn'] . '. ' . $text;
  $game['log'] = array_slice($game['log'], -12);
}

function addHit(array &$sorcerer, string ...$kinds): void {
  $sorcerer['hit'] = array_values(array_unique(array_merge($sorcerer['hit'], $kinds)));
}

function pronounceableId(): string {
  do {
    $id = '';
    for ($syllable = 0; $syllable < 3; $syllable++) {
      $id .= 'bdfgklmnprstvz'[random_int(0, 13)] . 'aeiou'[random_int(0, 4)];
    }
  } while (is_file(DATA_DIR . 'games/' . $id . '.php'));
  return $id;
}

function buildTerrain(): array {
  $terrain = [];
  $skyCells = [];
  for ($y = 0; $y < BOARD_HEIGHT; $y++) {
    $tiles = $y < SKY_ROWS ? SKY_TILES : ($y === SKY_ROWS ? HORIZON_TILES : GROUND_TILES);
    for ($x = 0; $x < BOARD_WIDTH; $x++) {
      $terrain[$y][$x] = $tiles[array_rand($tiles)];
      if ($y < SKY_ROWS) {
        $skyCells[] = [$x, $y];
      }
    }
  }
  shuffle($skyCells);
  [$moonX, $moonY] = $skyCells[0];
  [$starX, $starY] = $skyCells[1];
  $terrain[$moonY][$moonX] = 'sky-moon';
  $terrain[$starY][$starX] = 'sky-3';
  return $terrain;
}

function randomStartPositions(): array {
  do {
    $first = [random_int(0, BOARD_WIDTH - 1), random_int(SKY_ROWS + 1, BOARD_HEIGHT - 1)];
    $second = [random_int(0, BOARD_WIDTH - 1), random_int(SKY_ROWS + 1, BOARD_HEIGHT - 1)];
  } while (distance($first[0], $first[1], $second[0], $second[1]) < START_MIN_DISTANCE);
  return [$first, $second];
}

function facingTowards(int $x, int $enemyX, int $index): string {
  if ($enemyX === $x) {
    return $index === 0 ? 'r' : 'l';
  }
  return $enemyX < $x ? 'l' : 'r';
}

function createGame(string $firstEmail, string $secondEmail): array {
  $positions = randomStartPositions();
  $game = [
    'id' => pronounceableId(),
    'turn' => 1,
    'current' => 0,
    'winner' => null,
    'terrain' => buildTerrain(),
    'flowers' => [],
    'obstacles' => [],
    'eggs' => [],
    'bats' => [],
    'terrainDamage' => [],
    'log' => [],
    'players' => [],
  ];
  foreach ([$firstEmail, $secondEmail] as $index => $email) {
    $game['players'][] = [
      'email' => $email,
      'name' => PLAYERS[$index]['name'],
      'token' => bin2hex(random_bytes(6)),
      'x' => $positions[$index][0],
      'y' => $positions[$index][1],
      'hp' => MAX_HP,
      'memory' => '',
      'inventory' => array_fill_keys(array_keys(INVENTORY_ICONS), 0),
      'edgeCooldown' => 0,
      'frozen' => false,
      'slimy' => false,
      'trace' => [],
      'castTrace' => [],
      'pending' => null,
      'hit' => [],
      'facing' => facingTowards($positions[$index][0], $positions[1 - $index][0], $index),
    ];
  }
  return $game;
}

function flowerStage(array $game, array $flower): int
{
  return min(count(FLOWER_STAGE_IMAGES) - 1, intdiv($game['turn'] - $flower['born'], FLOWER_STAGE_TURNS));
}

function eggStage(array $game, array $egg): int
{
  return min(count(EGG_IMAGES) - 1, $game['turn'] - $egg['born']);
}

function growFlowers(array &$game): void {
  if (count($game['flowers']) >= FLOWER_MAX || random_int(1, 100) > FLOWER_SPAWN_CHANCE) {
    return;
  }
  $taken = [];
  foreach (array_merge($game['players'], $game['flowers'], $game['eggs']) as $thing) {
    $taken[$thing['x'] . ',' . $thing['y']] = true;
  }
  foreach ($game['obstacles'] as [$x, $y]) {
    $taken[$x . ',' . $y] = true;
  }
  for ($try = 0; $try < 40; $try++) {
    $x = random_int(0, BOARD_WIDTH - 1);
    $y = random_int(SKY_ROWS + 1, BOARD_HEIGHT - 1);
    if (!isset($taken[$x . ',' . $y])) {
      $element = FLOWER_ELEMENTS[array_rand(FLOWER_ELEMENTS)];
      $game['flowers'][] = ['x' => $x, 'y' => $y, 'element' => $element, 'born' => $game['turn']];
      return;
    }
  }
}

function obstacleAt(array $game, int $x, int $y): bool {
  foreach ($game['obstacles'] as [$obstacleX, $obstacleY]) {
    if ($obstacleX === $x && $obstacleY === $y) {
      return true;
    }
  }
  return false;
}

function plantObstacle(array &$game, int $x, int $y): void {
  foreach ($game['flowers'] as $key => $flower) {
    if ($flower['x'] === $x && $flower['y'] === $y) {
      unset($game['flowers'][$key]);
    }
  }
  $game['flowers'] = array_values($game['flowers']);
  if (obstacleAt($game, $x, $y)) {
    return;
  }
  $game['obstacles'][] = [$x, $y];
  $game['obstacles'] = array_slice($game['obstacles'], -OBSTACLE_MAX);
}

function addToInventory(array &$game, array &$me, string $item, string $source): void {
  if ($me['inventory'][$item] >= ITEM_MAX[$item]) {
    addLog($game, $me['name'] . ' ' . $source . ' but the inventory is full of ' . itemName($item));
    return;
  }
  $me['inventory'][$item]++;
  addLog($game, $me['name'] . ' ' . $source . ': ' . itemName($item) . ' +1');
}

function applyCellEffects(array &$game, array &$me, array $enemy): void {
  foreach ($enemy['trace'] as [$x, $y]) {
    if ($x === $me['x'] && $y === $me['y']) {
      $me['hp'] -= TRACE_DAMAGE;
      addLog($game, $me['name'] . ' steps on a lantern of ' . $enemy['name'] . ': -' . TRACE_DAMAGE);
      break;
    }
  }
  if (obstacleAt($game, $me['x'], $me['y'])) {
    $me['hp'] -= OBSTACLE_DAMAGE;
    addHit($me, 'pain');
    addLog($game, $me['name'] . ' is torn by an obstacle: -' . OBSTACLE_DAMAGE);
  }
  foreach ($game['flowers'] as $key => $flower) {
    if ($flower['x'] !== $me['x'] || $flower['y'] !== $me['y']) {
      continue;
    }
    if (flowerStage($game, $flower) === count(FLOWER_STAGE_IMAGES) - 1) {
      addToInventory($game, $me, $flower['element'], 'picks a ' . $flower['element'] . ' flower');
    } else {
      addLog($game, $me['name'] . ' tramples a young flower');
    }
    unset($game['flowers'][$key]);
    $game['flowers'] = array_values($game['flowers']);
    break;
  }
  chargeObstacleOnEdge($game, $me);
}

function chargeObstacleOnEdge(array &$game, array &$me): void {
  if (onEdge($me['x'], $me['y']) && $me['edgeCooldown'] === 0 && $me['inventory']['obstacle'] < ITEM_MAX['obstacle']) {
    addToInventory($game, $me, 'obstacle', 'is on the edge of the world');
    $me['edgeCooldown'] = EDGE_COOLDOWN;
  }
}

function moveSorcerer(array &$game, array &$me, array &$enemy, string $direction): string {
  [$dx, $dy] = DIRECTIONS[$direction];
  $x = $me['x'] + $dx;
  $y = $me['y'] + $dy;
  if (!onBoard($x, $y)) {
    addLog($game, $me['name'] . ' bumps into the edge of the world or the sky');
    return 'blocked';
  }
  if ($x === $enemy['x'] && $y === $enemy['y']) {
    if (!MELEE_KILLS) {
      addLog($game, $me['name'] . ' is blocked by ' . $enemy['name']);
      return 'blocked';
    }
    $enemy['hp'] = 0;
    addLog($game, $me['name'] . ' strikes ' . $enemy['name'] . ' face to face: instant death');
    return 'killed';
  }
  $me['trace'][] = [$me['x'], $me['y']];
  $me['trace'] = array_slice($me['trace'], -TRACE_LENGTH);
  $me['x'] = $x;
  $me['y'] = $y;
  if ($direction === 'l' || $direction === 'r') {
    $me['facing'] = $direction;
  }
  $me['memory'] = substr($me['memory'] . $direction, -MEMORY_LENGTH);
  applyCellEffects($game, $me, $enemy);
  return 'moved';
}

function learnSpellFromPattern(array &$game, array &$me): void {
  foreach (SPELLS as $key => $spell) {
    $length = strlen($spell['pattern']);
    if (substr($me['memory'], -$length) !== $spell['pattern']) {
      continue;
    }
    $me['memory'] = '';
    $me['castTrace'] = array_slice($me['trace'], -$length);
    addToInventory($game, $me, $key, 'draws the ' . $spell['name'] . ' pattern');
    return;
  }
}

function layEgg(array &$game, int $owner, array $me, array $enemy): void {
  $best = [$me['x'], $me['y']];
  $bestGap = PHP_INT_MAX;
  foreach ([-1, 0, 1] as $dx) {
    foreach ([-1, 0, 1] as $dy) {
      $x = $me['x'] + $dx;
      $y = $me['y'] + $dy;
      if (($dx === 0 && $dy === 0) || !onBoard($x, $y) || ($x === $enemy['x'] && $y === $enemy['y'])) {
        continue;
      }
      $gap = ($x - $enemy['x']) ** 2 + ($y - $enemy['y']) ** 2;
      if ($gap < $bestGap) {
        [$best, $bestGap] = [[$x, $y], $gap];
      }
    }
  }
  $game['eggs'][] = ['x' => $best[0], 'y' => $best[1], 'owner' => $owner, 'born' => $game['turn'] + 1];
  addLog($game, $me['name'] . ' lays a Slimy Bat egg on ' . squareName($best[0], $best[1]));
}

function castSpell(array &$game, int $index, string $key, array &$me, array &$enemy): void {
  $spell = SPELLS[$key];
  if ($spell['effect'] === 'heal') {
    $me['hp'] = min(MAX_HP, $me['hp'] + $spell['power']);
    addLog($game, $me['name'] . ' drinks an Elixir: +' . $spell['power']);
  } elseif ($spell['effect'] === 'bat') {
    layEgg($game, $index, $me, $enemy);
  } else {
    $enemy['hp'] -= $spell['power'];
    addHit($enemy, $key);
    $enemy['frozen'] = $enemy['frozen'] || ($spell['freeze'] ?? false);
    addLog($game, $me['name'] . ' casts ' . $spell['name'] . ': ' . $enemy['name'] . ' loses ' . $spell['power'] . (($spell['freeze'] ?? false) ? ', frozen' : ''));
  }
}

function useAction(array &$game, int $index, string $action, ?array $target, array &$me, array &$enemy): void {
  if ($action !== 'shock') {
    if ($me['inventory'][$action] < 1) {
      addLog($game, $me['name'] . ' has no ' . itemName($action) . ' in the inventory');
      return;
    }
    $me['inventory'][$action]--;
  }
  if (in_array($action, AIMED_ACTIONS, true)) {
    $me['pending'] = ['action' => $action, 'x' => $target[0], 'y' => $target[1]];
    return;
  }
  castSpell($game, $index, $action, $me, $enemy);
}

function burnSquare(array &$game, int $x, int $y): void {
  $game['terrainDamage'] = [[$x, $y]];
  $burntObstacles = count($game['obstacles']);
  $game['obstacles'] = array_values(array_filter($game['obstacles'], fn($obstacle) => $obstacle !== [$x, $y]));
  $burntBats = count($game['bats']);
  $game['bats'] = array_values(array_filter($game['bats'], fn($bat) => $bat['x'] !== $x || $bat['y'] !== $y));
  if ($burntObstacles > count($game['obstacles']) || $burntBats > count($game['bats'])) {
    addLog($game, 'The shock burns what stood on ' . squareName($x, $y));
  }
}

function resolvePending(array &$game, array &$attacker, array &$defender): void {
  $pending = $attacker['pending'];
  if ($pending === null) {
    return;
  }
  $attacker['pending'] = null;
  $square = squareName($pending['x'], $pending['y']);

  if ($pending['action'] === 'obstacle') {
    plantObstacle($game, $pending['x'], $pending['y']);
    addLog($game, $attacker['name'] . ' plants an obstacle on ' . $square);
    foreach ($game['players'] as &$sorcerer) {
      if ($sorcerer['x'] === $pending['x'] && $sorcerer['y'] === $pending['y']) {
        $sorcerer['hp'] -= OBSTACLE_DAMAGE;
        addHit($sorcerer, 'pain');
        addLog($game, $sorcerer['name'] . ' is torn by the new obstacle: -' . OBSTACLE_DAMAGE);
      }
    }
    unset($sorcerer);
    return;
  }

  $gap = distance($pending['x'], $pending['y'], $defender['x'], $defender['y']);
  if ($gap > 0) {
    burnSquare($game, $pending['x'], $pending['y']);
  }
  if ($gap > 1) {
    addLog($game, $attacker['name'] . ' Magic Shock on ' . $square . ' hits nothing');
    return;
  }
  $damage = random_int(SHOCK_DAMAGE[0], SHOCK_DAMAGE[1]);
  if ($gap === 1) {
    $damage = (int) round($damage * SPLASH_RATIO);
  }
  $defender['hp'] -= $damage;
  addHit($defender, 'pain');
  addLog($game, $attacker['name'] . ' Magic Shock on ' . $square . ' ' . ($gap === 0 ? 'hits' : 'land impact') . ' ' . $defender['name'] . ': -' . $damage);
}

function moveBats(array &$game): void {
  foreach ($game['bats'] as $key => $bat) {
    $enemy = &$game['players'][1 - $bat['owner']];
    for ($step = 0; $step < BAT_STEPS; $step++) {
      $bat['x'] += $enemy['x'] <=> $bat['x'];
      $bat['y'] += $enemy['y'] <=> $bat['y'];
      if ($bat['x'] === $enemy['x'] && $bat['y'] === $enemy['y']) {
        $enemy['hp'] -= BAT_DAMAGE;
        $enemy['slimy'] = true;
        addHit($enemy, 'pain');
        addLog($game, 'A Slimy Bat bites ' . $enemy['name'] . ': -' . BAT_DAMAGE);
        unset($game['bats'][$key]);
        continue 2;
      }
      if (obstacleAt($game, $bat['x'], $bat['y'])) {
        addLog($game, 'A Slimy Bat dies on an obstacle at ' . squareName($bat['x'], $bat['y']));
        unset($game['bats'][$key]);
        continue 2;
      }
    }
    $game['bats'][$key] = $bat;
  }
  unset($enemy);
  $game['bats'] = array_values($game['bats']);
}

function hatchEggs(array &$game): void {
  foreach ($game['eggs'] as $key => $egg) {
    if ($game['turn'] - $egg['born'] >= count(EGG_IMAGES)) {
      $game['bats'][] = ['x' => $egg['x'], 'y' => $egg['y'], 'owner' => $egg['owner']];
      addLog($game, 'A Slimy Bat hatches on ' . squareName($egg['x'], $egg['y']));
      unset($game['eggs'][$key]);
    }
  }
  $game['eggs'] = array_values($game['eggs']);
}

function findWinner(array $game, int $moverIndex): ?int
{
  if ($game['players'][1 - $moverIndex]['hp'] <= 0) {
    return $moverIndex;
  }
  return $game['players'][$moverIndex]['hp'] <= 0 ? 1 - $moverIndex : null;
}

function playTurn(array &$game, int $index, string $moves, ?string $action, ?array $target): void {
  $me = &$game['players'][$index];
  $enemy = &$game['players'][1 - $index];

  $allowedMoves = $me['frozen'] ? FROZEN_MOVES : MOVES_PER_TURN;
  $biteDamagePerStep = $me['slimy'] ? BAT_BITE_STEP_DAMAGE : 0;
  $me['frozen'] = false;
  $me['slimy'] = false;
  $me['hit'] = [];
  $game['terrainDamage'] = [];
  $me['castTrace'] = [];
  $me['edgeCooldown'] = max(0, $me['edgeCooldown'] - 1);
  chargeObstacleOnEdge($game, $me);

  $steps = $moves === '' ? [] : str_split(substr($moves, 0, $allowedMoves));
  foreach ($steps as $direction) {
    $outcome = moveSorcerer($game, $me, $enemy, $direction);
    if ($outcome === 'moved' && $biteDamagePerStep > 0) {
      $me['hp'] -= $biteDamagePerStep;
      addLog($game, $me['name'] . ' is still slimy: -' . $biteDamagePerStep);
    }
    if ($outcome === 'killed' || $me['hp'] <= 0) {
      break;
    }
    if ($outcome === 'moved') {
      learnSpellFromPattern($game, $me);
    }
  }

  if ($me['hp'] > 0 && $enemy['hp'] > 0) {
    if ($action !== null) {
      useAction($game, $index, $action, $target, $me, $enemy);
    }
    resolvePending($game, $enemy, $me);
  }

  $game['winner'] = findWinner($game, $index);
  if ($game['winner'] === null) {
    $game['current'] = 1 - $index;
    $game['turn']++;
    moveBats($game);
    hatchEggs($game);
    $game['winner'] = findWinner($game, $index);
  }
  if ($game['winner'] === null) {
    growFlowers($game);
  }
}
