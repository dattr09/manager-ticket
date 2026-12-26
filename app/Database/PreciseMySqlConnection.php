<?php

namespace App\Database;

use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Query\Grammars\MySqlGrammar;

/** Giữ phần micro giây khi so sánh thời điểm, khớp với cột DATETIME(6). */
class PreciseMySqlConnection extends MySqlConnection
{
    protected function getDefaultQueryGrammar()
    {
        return new class($this) extends MySqlGrammar
        {
            public function getDateFormat()
            {
                return 'Y-m-d H:i:s.u';
            }
        };
    }
}
