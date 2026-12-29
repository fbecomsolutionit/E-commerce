<?php

/*
| English validation messages for the rules used on the storefront.
| Mirrors lang/bn/validation.php (same keys, English text): the visitor
| language switcher (B4) sets the locale, and these messages follow it.
*/

return [
    'required' => 'The :attribute field is required.',
    'email' => 'Please enter a valid email address.',
    'exists' => 'The selected :attribute is invalid.',
    'integer' => 'The :attribute must be a number.',
    'boolean' => 'The :attribute field is invalid.',
    'in' => 'The selected :attribute is invalid.',
    'regex' => 'The :attribute format is invalid.',
    'string' => 'The :attribute field is invalid.',
    'numeric' => 'The :attribute must be a number.',
    'min' => [
        'string' => 'The :attribute must be at least :min characters.',
        'numeric' => 'The :attribute must be at least :min.',
    ],
    'max' => [
        'string' => 'The :attribute may not be greater than :max characters.',
        'numeric' => 'The :attribute may not be greater than :max.',
        'file' => 'The :attribute may not be greater than :max kilobytes.',
    ],
    'image' => 'The :attribute must be an image.',
    'attributes' => [],
];
