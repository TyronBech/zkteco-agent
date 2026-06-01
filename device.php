<?php

use Rats\Zkteco\Lib\ZKTeco;

function fetchAttendance()
{
    $config = require 'config.php';

    $zk = new ZKTeco(
        $config['device_ip'],
        $config['device_port']
    );

    $zk->connect();

    $logs = $zk->getAttendance();

    $zk->disconnect();

    return $logs;
}