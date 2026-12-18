<?php

return [

    // Shown in the footer and the What's New page (latest entry in docs/RELEASE_NOTES.md).
    'version' => '3.0.0',

    // The regional support units that have their own cashier. Field offices and satellite
    // offices always do; the other divisions (ORD, PSED, PALD, LSD) do not issue receipts.
    'cashier_divisions' => ['HRD', 'MSD', 'ESD'],

];
