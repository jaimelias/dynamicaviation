<?php

if (!defined('WPINC')) exit;

final class Dynamic_Aviation_Params extends Dy_Params
{
    public const PHONE_PATTERN = '0*[1-9][0-9]*';

    public static function scope(string $category): string
    {
        return $category === 'transaction_details'
            ? Dy_Transaction_Params::scope($category)
            : parent::scope($category);
    }

    private static function flight_time(string $date, string $time): ?DateTimeImmutable
    {
        if (!is_valid_date($date) || !is_valid_time($time)) return null;

        // PHP shifts nonexistent local times forward during a daylight-saving gap.
        $local = substr($date, 0, 10) . ' ' . str_pad($time, 8, '0', STR_PAD_LEFT);
        $flight = DateTimeImmutable::createFromFormat('!Y-m-d h:i A', $local, wp_timezone());
        return $flight && $flight->format('Y-m-d h:i A') === $local ? $flight : null;
    }

    protected static function definitions(): array
    {
        // Both supported date formats use the separate flight time for the itinerary.
        $day = static fn(string $date): string => substr($date, 0, 10);
        $airport = static fn(string $value): bool => preg_match('/^[A-Z0-9]{1,12}$/D', $value) === 1;
        $aircraft = static fn(string $value, array $values): bool => $values['aircraft_id'] > 0 ? $value !== '' : $value === '';
        $contact = Dy_Transaction_Params::contact_fields('POST');
        $contact['phone']['form']['validate'] = static fn(string $value): bool =>
            preg_match('/^' . self::PHONE_PATTERN . '$/D', $value) === 1;
        $contact['country_calling_code']['form']['validate'] = static fn(string $value): bool =>
            filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
        $contact['repeat_email']['form']['validate'] = static fn(string $value, array $values): bool =>
            is_email($value) && $value === $values['email'];

        $fields = [
            'flight_details' => [
                'pax_num' => self::integer(4, 'METHOD', static fn(int $count): bool =>
                    $count > 0 && (secure_server('REQUEST_METHOD') === 'POST' || $count <= 20)),
                'aircraft_flight' => self::integer(1, 'METHOD', static fn(int $type): bool => in_array($type, [0, 1], true)),
                'start_date' => self::field(19, source: 'METHOD', validate: static fn(string $v): bool =>
                    is_valid_date($v) && $day($v) >= current_datetime()->format('Y-m-d')),
                'start_time' => self::field(8, source: 'METHOD', validate: static function (string $v, array $trip): bool {
                    $start = self::flight_time($trip['start_date'], $v);
                    // The picker has no UTC offset to distinguish the two occurrences of a repeated minute.
                    return $start !== null && $start->format('Y-m-d H:i') >= current_datetime()->format('Y-m-d H:i');
                }),
                'end_date' => self::field(19, source: 'METHOD', validate: static fn(string $v, array $trip): bool =>
                    $trip['aircraft_flight'] === 1 ? is_valid_date($v) && $day($v) >= $day($trip['start_date']) : $v === ''),
                'end_time' => self::field(8, source: 'METHOD', validate: static function (string $v, array $trip): bool {
                    if ($trip['aircraft_flight'] !== 1) return $v === '';
                    $start = self::flight_time($trip['start_date'], $trip['start_time']);
                    $end = self::flight_time($trip['end_date'], $v);
                    return $end !== null && ($start === null || $end > $start);
                }),
            ],
            'routes' => [
                'fly' => self::field(200, 'strval', source: 'ROUTE',
                    validate: static fn(string $slug): bool => preg_match('/^[a-z0-9-]+$/D', $slug) === 1),
                'instant_quote' => self::field(25, 'strval', source: 'ROUTE'),
                'tx-submit' => self::field(36, 'strval', source: 'ROUTE'),
            ],
            'itinerary' => [
                'aircraft_origin' => self::field(12, 'strtoupper', validate: $airport),
                'aircraft_destination' => self::field(12, 'strtoupper', validate: static fn(string $v, array $values): bool =>
                    $airport($v) && $v !== $values['aircraft_origin']),
                'start_itinerary' => self::field(256),
                'end_itinerary' => self::field(256),
            ],
            'aircraft_details' => [
                'aircraft_id' => self::integer(20, validate: static fn(int $v): bool =>
                    $v > 0 || !self::present('aircraft_details', 'aircraft_id')),
                'aircraft_seats' => self::integer(4, validate: static fn(int $v, array $values): bool =>
                    $values['aircraft_id'] > 0 ? $v > 0 : $v === 0),
                'aircraft_weight' => self::field(128, validate: $aircraft),
                'aircraft_url' => self::field(2048, 'esc_url_raw', validate: static fn(string $v, array $values): bool =>
                    $aircraft($v, $values) && ($v === '' || filter_var($v, FILTER_VALIDATE_URL) !== false)),
                'charter_price' => self::field(32, 'floatval', 0.0, validate: static fn(float $v, array $values): bool =>
                    $values['aircraft_id'] > 0 ? $v > 0 : $v === 0.0),
                'title' => self::field(255, validate: $aircraft),
                'aircraft_title_hash' => self::field(64, validate: static fn(string $v, array $values): bool =>
                    $v === '' || ($values['aircraft_id'] > 0 && preg_match('/^[a-f0-9]{64}$/D', $v) === 1)),
            ],
            'contact_details' => $contact,
            'transaction_details' => Dy_Transaction_Params::identity_fields(),
            'admin_details' => [
                'aviation_nonce' => self::field(12),
                'aircraft_rates' => self::field(1048576, 'strval', validate: static fn(string $v): bool =>
                    $v === '' || Dynamic_Aviation_Utilities::rate_rows($v) !== null),
                'aircraft_flights' => self::integer(3, validate: static fn(int $v): bool => $v >= 1 && $v <= 100),
                'aircraft_type' => self::field(4),
                'aircraft_base_iata' => self::field(12),
                'aircraft_base_name' => self::field(255),
                'aircraft_base_city' => self::field(255),
                'aircraft_base_lat' => self::field(32),
                'aircraft_base_lon' => self::field(32),
                'aircraft_passengers' => self::field(8),
                'aircraft_range' => self::field(32),
                'aircraft_cruise_speed' => self::field(32),
                'aircraft_max_altitude' => self::field(32),
                'aircraft_takeoff_field' => self::field(32),
                'aircraft_manufacturer' => self::field(128),
                'aircraft_model' => self::field(128),
                'aircraft_year_of_construction' => self::field(4),
                'aircraft_price_per_hour' => self::field(32),
            ],
        ];
        foreach ($fields as $group => $params) {
            foreach ($params as $key => $field) {
                $fields[$group][$key]['form']['error'] = static fn(): string =>
                    sprintf(__('The required parameter "%s" is missing or invalid.', 'dynamicaviation'), $key);
            }
        }
        return $fields;
    }

    /** Check the generated button payload without reading or rejecting the current request. */
    public static function valid_offer(array $offer): bool
    {
        $scope = self::scope('aircraft_details');
        foreach (self::fields('aircraft_details') as $key => $field) {
            $value = $offer[$key] ?? $field['default'];
            if (!Dy_WAF::allows($scope, $key, $value) || !$field['form']['validate']($value, $offer)) return false;
        }
        return true;
    }

    public static function fly(): string
    {
        $slug = self::get('routes', 'fly');
        if ($slug === '') return '';
        if (self::fields('routes')['fly']['form']['validate']($slug)) return $slug;
        dy_errors::add(__('Invalid Destination', 'dynamicaviation'), 404);
        return '';
    }

    public static function validate_search(): bool
    {
        $route = Dynamic_Aviation_Utilities::resolve_route();
        $errors = [];
        if (!$route) $errors[] = self::fields('itinerary')['aircraft_origin']['form']['error']();
        if (!$route || $route->aircraft_destination === $route->aircraft_origin) {
            $errors[] = self::fields('itinerary')['aircraft_destination']['form']['error']();
        }
        if ($errors) dy_errors::add($errors, 400);
        return self::validate('flight_details') && !$errors;
    }
}
