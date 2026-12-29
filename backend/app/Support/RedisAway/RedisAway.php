<?php

namespace App\Support\RedisAway;

use RedisException;

/** The shared Redis is known to be away: said at once, without asking it (Outage). A RedisException to everybody else. */
final class RedisAway extends RedisException {}
