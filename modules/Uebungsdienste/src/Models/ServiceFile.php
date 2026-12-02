<?php

namespace Modules\Uebungsdienste\src\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file for the participants of a Dienst (PDF, picture, Office), kept in the database and served only
 * through FileResponse (route uebungsdienste.file, parents uebungsdienste.parent-file).
 *
 * @property int $id
 * @property int $service_id
 * @property string $filename
 * @property int $size
 */
class ServiceFile extends Model
{
    protected $table = 'ud_service_files';

    public const MAX_KB = 10240;

    /** Files per Dienst */
    public const MAX_FILES = 10;

    protected $fillable = ['service_id', 'filename', 'size', 'data', 'created_by'];

    protected $hidden = ['data'];

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'service_id');
    }

    /** "1,2 MB" */
    public function sizeLabel(): string
    {
        return $this->size >= 1048576 ? str_replace('.', ',', (string) round($this->size / 1048576, 1)).' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }
}
