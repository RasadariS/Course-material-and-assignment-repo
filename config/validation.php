<?php
declare(strict_types=1);

/*
 * One set of validation rules used twice:
 *   - in the HTML form:   <input <?php echo validationAttributes('nic'); ?>>
 *   - on the server:      validationCheck('nic', $value)  -> null (ok) or an error message
 *
 * Keeping both on the same pattern means the browser and PHP can never disagree.
 * The patterns are written so they also work in browsers that compile the
 * HTML "pattern" attribute with the stricter "v" flag (hyphen and slash escaped).
 */

if (!function_exists('validationRules')) {

  function validationRules(): array
  {
    return [
      'full_name' => [
        'label' => 'Full name',
        'pattern' => '\p{L}[\p{L}\p{M} .\'\-]{1,149}',
        'message' => 'Full name must be 2 to 150 characters: letters, spaces, dots, apostrophes and hyphens only.',
      ],
      'nic' => [
        'label' => 'NIC',
        'pattern' => '[0-9]{9}[VvXx]|[0-9]{12}',
        'message' => 'Enter a valid NIC: 9 digits followed by V or X, or 12 digits.',
      ],
      'email' => [
        'label' => 'Email address',
        'pattern' => null,
        'message' => 'Enter a valid email address (up to 150 characters).',
      ],
      'phone' => [
        'label' => 'Contact number',
        'pattern' => '\+?[0-9]{9,15}',
        'message' => 'Enter a valid contact number: 9 to 15 digits, optionally starting with +, no spaces.',
      ],
      'registration_number' => [
        'label' => 'Registration number',
        'pattern' => '[A-Za-z0-9][A-Za-z0-9.\/_\-]{0,49}',
        'message' => 'Registration number may use letters, numbers and . / _ - only (up to 50 characters).',
      ],
      'employee_code' => [
        'label' => 'Employee code',
        'pattern' => '[A-Za-z0-9][A-Za-z0-9.\/_\-]{0,49}',
        'message' => 'Employee code may use letters, numbers and . / _ - only (up to 50 characters).',
      ],
      'login_id' => [
        'label' => 'User name',
        'pattern' => '[A-Za-z0-9][A-Za-z0-9.\/_\-]{0,49}',
        'message' => 'Enter a valid registration number or employee code.',
      ],
      'department' => [
        'label' => 'Department',
        'pattern' => '[\p{L}\p{N}][\p{L}\p{N} .,\'\-]{1,99}',
        'message' => 'Department must be 2 to 100 characters: letters, numbers, spaces and . , \' - only.',
      ],
      'code' => [
        'label' => 'Code',
        'pattern' => '[A-Za-z0-9][A-Za-z0-9 .\/_\-]{0,49}',
        'message' => 'Codes may use letters, numbers, spaces and . / _ - only (up to 50 characters).',
      ],
      'name' => [
        'label' => 'Name',
        'pattern' => '[\p{L}\p{N}][\p{L}\p{N}\p{M} .,\'\/\-]{1,149}',
        'message' => 'Names must be 2 to 150 characters: letters, numbers, spaces and . , \' / - only.',
      ],
      'academic_year' => [
        'label' => 'Academic year',
        'pattern' => '[0-9]{4}([\/\-][0-9]{4})?',
        'message' => 'Enter the academic year as 2026 or 2025/2026.',
      ],
    ];
  }

  /* Returns null when the value is fine, otherwise the message to show the user. */
  function validationCheck(string $key, string $value, bool $required = true): ?string
  {
    $rules = validationRules();
    if (!isset($rules[$key])) {
      throw new InvalidArgumentException('Unknown validation rule: ' . $key);
    }
    $rule = $rules[$key];
    $value = trim($value);

    if ($value === '') {
      return $required ? $rule['label'] . ' is required.' : null;
    }

    if ($key === 'email') {
      return strlen($value) <= 150 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? null : $rule['message'];
    }

    return preg_match('/^(?:' . $rule['pattern'] . ')$/Du', $value) === 1 ? null : $rule['message'];
  }

  /* HTML attributes (pattern + title) for the same rule, already escaped. */
  function validationAttributes(string $key): string
  {
    $rules = validationRules();
    if (!isset($rules[$key]) || $rules[$key]['pattern'] === null) {
      return '';
    }
    return 'pattern="' . htmlspecialchars($rules[$key]['pattern'], ENT_QUOTES, 'UTF-8') . '" ' .
      'title="' . htmlspecialchars($rules[$key]['message'], ENT_QUOTES, 'UTF-8') . '"';
  }
}
