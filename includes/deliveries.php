<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function routerOnlyDigits(string $value): string
{
    return preg_replace('/\D+/', '', $value) ?? '';
}

function routerDeliveryInput(array $input): array
{
    $rawPhone = trim((string) ($input['recipient_phone'] ?? ''));
    $rawPostalCode = trim((string) ($input['postal_code'] ?? ''));
    $rawNumber = trim((string) ($input['number'] ?? ''));
    $data = [
        'recipient_name' => trim((string) ($input['recipient_name'] ?? '')),
        'recipient_phone' => routerOnlyDigits((string) ($input['recipient_phone'] ?? '')),
        'postal_code' => routerOnlyDigits((string) ($input['postal_code'] ?? '')),
        'street' => trim((string) ($input['street'] ?? '')),
        'number' => trim((string) ($input['number'] ?? '')),
        'complement' => trim((string) ($input['complement'] ?? '')),
        'district' => trim((string) ($input['district'] ?? '')),
        'city' => trim((string) ($input['city'] ?? '')),
        'state' => strtoupper(trim((string) ($input['state'] ?? ''))),
        'reference_note' => trim((string) ($input['reference_note'] ?? '')),
    ];

    $errors = [];
    if ($data['postal_code'] !== '' && (strlen($data['postal_code']) !== 8 || $rawPostalCode !== $data['postal_code'])) {
        $errors[] = 'O CEP deve ter 8 números quando informado.';
    }
    if ($data['number'] === '' || !preg_match('/^\d+$/', $rawNumber)) {
        $errors[] = 'Informe o número do endereço usando somente algarismos.';
    }
    if ($data['street'] === '') {
        $errors[] = 'Informe o logradouro.';
    }
    if ($data['city'] === '') {
        $errors[] = 'Informe a cidade.';
    }
    if (!preg_match('/^[A-Z]{2}$/', $data['state'])) {
        $errors[] = 'Informe a UF com duas letras.';
    }
    if ($rawPhone !== '' && (!preg_match('/^\d{10,15}$/', $rawPhone) || $data['recipient_phone'] !== $rawPhone)) {
        $errors[] = 'Informe o celular usando somente 10 a 15 números.';
    }

    $parts = array_filter([
        trim($data['street'] . ', ' . $data['number']),
        $data['complement'], $data['district'],
        trim($data['city'] . ' - ' . $data['state']),
        $data['postal_code'] !== '' ? 'CEP ' . $data['postal_code'] : '',
    ]);
    $data['address_text'] = implode(', ', $parts);
    return [$data, $errors];
}
