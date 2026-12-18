<?php

/*
 * Defaults for sap:publish. Each one can be overridden per run on the command line.
 */
return [

    // Connection written into every model. It must exist in config/database.php.
    'connection' => env('SAP_DB_CONNECTION', 'sap'),

    // Models go to {path}/{Category}/{TABLE}.php as {namespace}\{Category}\{TABLE}.
    'path' => app_path('Models/SAP'),
    'namespace' => 'App\\Models\\SAP',

    // Add a $fillable list with every field.
    'fillable' => false,

    // Add relationships to tables that have a published model.
    'relations' => true,

];
