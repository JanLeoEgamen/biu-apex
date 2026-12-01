<?php

namespace App\Support;

use RuntimeException;

// Someone pressed Stop before the request left for MergePoint.
class SyncStopped extends RuntimeException {}
