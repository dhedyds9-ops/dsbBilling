<?php

declare(strict_types=1);

namespace App\Models\CRM;

use App\Models\Workforce\MaterialUsage as WorkforceMaterialUsage;

/**
 * Backward compatibility proxy for CRM namespace.
 * Delegates directly to SSOT App\Models\Workforce\MaterialUsage.
 */
class MaterialUsage extends WorkforceMaterialUsage
{
    // Inherits all unified fields, casts, and relations from App\Models\Workforce\MaterialUsage
}
