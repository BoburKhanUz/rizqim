<?php

/** RIZQIM's own couriers ("fleet", docs/PHASE8_COURIERS_PLAN.md stage 2). */
return [
    // The server's switch. Off: no store may choose RIZQIM, no new order is priced by its tariff, nothing new is asked of
    // the database. An order already on its way with a RIZQIM courier is finished and booked as it began.
    'enabled' => filter_var(env('FLEET_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
];
