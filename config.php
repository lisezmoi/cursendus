<?php
const DATA_DIR = 'data/';
const DATA_HEADER = "<?php die;?>\n";

const BOARD_WIDTH = 13;
const BOARD_HEIGHT = 16;
const SKY_ROWS = 2;

const MAX_HP = 100;
const MOVES_PER_TURN = 3;
const FROZEN_MOVES = 1;
const START_MIN_DISTANCE = 8;
const MELEE_KILLS = true;

const SHOCK_DAMAGE = [10, 12];
const SPLASH_RATIO = 0.35;
const SHOCK_IMAGE = 'orb-fire.gif';
const DAMAGE_IMAGE = 'damages/damage-%s.gif';
const PAIN_IMAGE = 'damages/damage-pain-%d-%s.gif';

const MEMORY_LENGTH = 8;
const TRACE_LENGTH = 10;
const TRACE_DAMAGE = 4;
const TRACE_FADE_AT = [3, 6, 8];

const OBSTACLE_DAMAGE = 20;
const OBSTACLE_MAX = 6;
const TERRAIN_DAMAGE_IMAGE = 'terrain-damage.gif';
const OBSTACLE_IMAGE = 'obstacle.gif';
const EDGE_COOLDOWN = 3;

const BAT_STEPS = 2;
const BAT_DAMAGE = 10;
const BAT_BITE_STEP_DAMAGE = 5;
const EGG_IMAGES = ['egg-0.gif', 'egg-1.gif'];

const FLOWER_SPAWN_CHANCE = 50;
const FLOWER_MAX = 4;
const FLOWER_STAGE_TURNS = 2;
const FLOWER_STAGE_IMAGES = ['bud-1.gif', 'bud-2.gif', 'soon-%s.gif', 'flower-%s.gif'];
const FLOWER_ELEMENTS = ['fire', 'ice'];
const ITEM_MAX = ['fire' => 3, 'ice' => 3, 'elixir' => 3, 'bat' => 1, 'obstacle' => 1];
const INVENTORY_ICONS = [
  'fire' => 'flower-fire-transparent.gif',
  'ice' => 'flower-ice-transparent.gif',
  'elixir' => 'spells/elixir.gif',
  'bat' => 'egg-0.gif',
  'obstacle' => 'spells/bud-icon.gif',
];

const SPELLS = [
  'fire' => ['name' => 'Fireball', 'pattern' => 'ddld', 'effect' => 'damage', 'power' => 30, 'image' => 'spells/fireball.gif'],
  'ice' => ['name' => 'Iceball', 'pattern' => 'luur', 'effect' => 'damage', 'power' => 25, 'freeze' => true, 'image' => 'spells/iceball.gif'],
  'bat' => ['name' => 'Slimy Bat', 'pattern' => 'urdl', 'effect' => 'bat', 'image' => 'egg-0.gif'],
  'elixir' => ['name' => 'Elixir', 'pattern' => 'urur', 'effect' => 'heal', 'power' => 10, 'image' => 'spells/elixir.gif'],
];
const AIMED_ACTIONS = ['shock', 'obstacle'];
const ACTION_WORDS = [
  'shock' => 'shock',
  'obstacle' => 'obstacle',
  'fire' => 'fire',
  'fireball' => 'fire',
  'ice' => 'ice',
  'iceball' => 'ice',
  'elixir' => 'elixir',
  'bat' => 'bat',
];

const PLAYERS = [
  ['name' => 'Amthyst', 'slug' => 'amthyst', 'color' => '#C77AD3'],
  ['name' => 'Dr. Black', 'slug' => 'drblack', 'color' => '#FFFFFF'],
];

const SKY_TILES = ['sky-1', 'sky-1', 'sky-1', 'sky-1', 'sky-1', 'sky-1', 'sky-2'];
const HORIZON_TILES = ['top-1', 'top-1', 'top-1', 'top-1', 'top-1', 'top-1', 'top-1', 'top-1', 'top-1', 'top-2'];
const GROUND_TILES = [
  'ground-1', 'ground-1', 'ground-1', 'ground-1', 'ground-1', 'ground-1', 'ground-1', 'ground-1', 'ground-1', 'ground-1', 'ground-1', 'ground-1',
  'ground-2', 'ground-3', 'ground-4', 'ground-5', 'ground-5', 'ground-5', 'ground-6',
];

const DIRECTIONS = ['u' => [0, -1], 'd' => [0, 1], 'l' => [-1, 0], 'r' => [1, 0]];
const ARROWS = ['u' => '↑', 'd' => '↓', 'l' => '←', 'r' => '→'];
const DIRECTION_WORDS = [
  'up' => 'u', 'north' => 'u', 'down' => 'd', 'south' => 'd',
  'left' => 'l', 'west' => 'l', 'right' => 'r', 'east' => 'r',
  'u' => 'u', 'd' => 'd', 'l' => 'l', 'r' => 'r',
  'n' => 'u', 's' => 'd', 'w' => 'l', 'e' => 'r',
];
