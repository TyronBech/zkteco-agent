<?php

require 'vendor/autoload.php';
require 'device.php';
require 'push.php';

$logs = fetchAttendance();

if (!empty($logs)) {
    sendToLaravel($logs);
}