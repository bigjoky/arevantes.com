<?php

namespace App\Services\Store;

use RuntimeException;

/** La foto no se llega a abrir: sin reducir no cabe en la memoria del servidor. */
class StoreImageTooLarge extends RuntimeException {}
