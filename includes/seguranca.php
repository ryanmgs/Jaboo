<?php

/** Perguntas usadas no cadastro, nas configurações e na recuperação de senha. */
if (!function_exists('jaboo_perguntas_seguranca')) {
    function jaboo_perguntas_seguranca(): array
    {
        return [
            'animal' => 'Qual foi o nome do seu primeiro animal de estimação?',
            'cidade' => 'Em qual cidade você nasceu?',
            'apelido' => 'Qual era seu apelido na infância?',
            'professor' => 'Qual era o primeiro nome de um professor marcante?',
            'comida' => 'Qual era sua comida favorita na infância?'
        ];
    }
}

/** Padroniza a resposta para ignorar diferenças de maiúsculas e espaços. */
if (!function_exists('jaboo_normalizar_resposta_seguranca')) {
    function jaboo_normalizar_resposta_seguranca(string $resposta): string
    {
        $resposta = trim($resposta);
        $compactada = preg_replace('/\s+/u', ' ', $resposta);
        if (is_string($compactada)) {
            $resposta = $compactada;
        }

        return function_exists('mb_strtolower')
            ? mb_strtolower($resposta, 'UTF-8')
            : strtolower($resposta);
    }
}

if (!function_exists('jaboo_hash_resposta_seguranca')) {
    function jaboo_hash_resposta_seguranca(string $resposta): string
    {
        $algoritmo = defined('PASSWORD_ARGON2ID')
            ? PASSWORD_ARGON2ID
            : PASSWORD_DEFAULT;

        return password_hash(
            jaboo_normalizar_resposta_seguranca($resposta),
            $algoritmo
        );
    }
}

/** Chave que limita tentativas por combinação de e-mail e endereço IP. */
if (!function_exists('jaboo_chave_tentativa_recuperacao')) {
    function jaboo_chave_tentativa_recuperacao(string $email): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'desconhecido');
        $emailNormalizado = function_exists('mb_strtolower')
            ? mb_strtolower(trim($email), 'UTF-8')
            : strtolower(trim($email));

        return hash('sha256', $emailNormalizado . '|' . $ip);
    }
}