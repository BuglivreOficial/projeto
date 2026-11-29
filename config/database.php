<?php

/**
 * Conexão MySQL (usada pela camada de persistência da aplicação).
 * Todos os valores podem ser sobrescritos pelas variáveis de ambiente DB_*.
 */
return [
    'host' => $_ENV['DB_HOST'] ?? '127.0.0.1',
    'port' => (int) ($_ENV['DB_PORT'] ?? 3306),
    'database' => $_ENV['DB_DATABASE'] ?? 'projeto',
    'username' => $_ENV['DB_USERNAME'] ?? 'projeto',
    'password' => $_ENV['DB_PASSWORD'] ?? '',
    'charset' => 'utf8mb4',
];
