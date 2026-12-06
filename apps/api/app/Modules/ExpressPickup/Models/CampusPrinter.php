<?php

namespace App\Modules\ExpressPickup\Models;

use App\Common\Models\Concerns\EncryptsSecret;
use App\Common\Models\Concerns\HasPublicId;
use App\Modules\Campus\Models\Concerns\BelongsToCampus;
use App\Modules\ExpressPickup\Printers\PrinterTarget;
use Illuminate\Database\Eloquent\Model;

class CampusPrinter extends Model implements PrinterTarget
{
    use BelongsToCampus;
    use EncryptsSecret;
    use HasPublicId;

    public const VENDOR_FEIE = 'feie';

    public const VENDOR_DAQU = 'daqu';

    public const VENDOR_SHANGPENG = 'shangpeng';

    public const VENDORS = [
        self::VENDOR_FEIE => '飞鹅',
        self::VENDOR_DAQU => '大趋',
        self::VENDOR_SHANGPENG => '商鹏',
    ];

    protected $fillable = [
        'public_id', 'campus_id', 'name', 'vendor', 'sn', 'username', 'secret_encrypted',
        'paper_width', 'template', 'status', 'last_test_at', 'last_test_status',
        'last_test_message', 'created_by_admin_id', 'updated_by_admin_id',
    ];

    protected $hidden = ['secret_encrypted'];

    protected function casts(): array
    {
        return [
            'paper_width' => 'integer',
            'last_test_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function vendor(): string
    {
        return (string) $this->vendor;
    }

    public function sn(): string
    {
        return (string) $this->sn;
    }

    public function username(): ?string
    {
        return $this->username === null ? null : (string) $this->username;
    }

    public function paperWidth(): int
    {
        return (int) $this->paper_width;
    }
}
