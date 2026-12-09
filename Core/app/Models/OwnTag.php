<?php

namespace App\Models;

/**
 * Alias for the unified static catalog (`tags`). Kept so admin/member routes
 * and tests that type-hint OwnTag continue to resolve.
 */
class OwnTag extends Tag {}
