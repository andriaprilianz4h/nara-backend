<?php

namespace App\Domains\Reporting;

use Illuminate\Database\Eloquent\Model;

final class ReportRow extends Model
{
    public $timestamps = false;

    public static function insertRow(string $table, array $attributes): int
    {
        $row = new self;
        $row->setTable('reporting.'.$table.'_t')->setKeyName($table.'_id')->forceFill($attributes);
        abort_unless($row->save(), 503);

        return $row->getKey();
    }
}
