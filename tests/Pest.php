<?php

use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

require_once __DIR__ . '/Helpers.php';

uses()
	->beforeEach( function () { setUp(); maiep_stub_wp_helpers(); } )
	->afterEach( function () { tearDown(); } )
	->in( 'Unit' );
