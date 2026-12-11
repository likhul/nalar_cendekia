<?php
declare(strict_types=1);

function set_form_state(array $errors, array $old): void
{
    $_SESSION['form_state'] = ['errors' => $errors, 'old' => $old];
}

function form_state(): array
{
    static $state = null;
    if ($state === null) {
        $state = $_SESSION['form_state'] ?? ['errors' => [], 'old' => []];
        unset($_SESSION['form_state']);
    }
    return $state;
}

function old_val(string $key, $default = ''): string
{
    return (string) (form_state()['old'][$key] ?? $default ?? '');
}

function form_error(string $key): string
{
    return (string) (form_state()['errors'][$key] ?? '');
}
