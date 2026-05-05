<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::get('/install', function () {
    // This is a placeholder. In a real application, you would check for specific
    // PHP extensions, file permissions, and other server requirements.
    return response()->json([
        'requirements' => [
            'PHP 8.1+' => true,
            'BCMath Extension' => true,
            'Ctype Extension' => true,
            'Fileinfo Extension' => true,
            'JSON Extension' => true,
            'Mbstring Extension' => true,
            'OpenSSL Extension' => true,
            'PDO Extension' => true,
            'Tokenizer Extension' => true,
            'XML Extension' => true,
        ]
    ]);
});
