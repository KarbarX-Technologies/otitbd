<?php

return [

    /*
    | The family tree. Off: every tree address answers 404 and no page mentions it.
    */
    'family_tree' => (bool) env('FEATURE_FAMILY_TREE', false),

];
