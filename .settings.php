<?php


/*
return [
    'controllers' => [
        'value' => [
            'namespaces' => [
                '\SmartPerfTesting\Infrastructure\Controller',
            ],
            'defaultNamespace' => '\SmartPerfTesting\Infrastructure\Controller',
        ],
        'readonly' => true,
    ],
];
*/

return [
    'controllers' => [
        'value' => [
            'namespaces' => [
                '\\SmartPerfTesting\\Infrastructure\\Controller',  // Namespace ваших контроллеров (как в Auth.php)
            ],
            'defaultNamespace' => '\\SmartPerfTesting\\Infrastructure\\Controller',  // Опционально, для упрощения вызова
        ],
        'readonly' => true,  // Защищает от изменений в runtime
    ],
];
