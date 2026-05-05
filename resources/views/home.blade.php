@extends('layouts.app')

@section('content')
    <div class="container mx-auto">
        <div class="flex flex-wrap justify-center">
            <div class="w-full max-w-lg">
                <div class="bg-white shadow-md rounded-lg p-8">
                    <h1 class="text-4xl font-bold text-center mb-8">Welcome to our website!</h1>
                    <p class="text-lg text-gray-700 text-center mb-8">Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed euismod, nisl eget aliquam ultricies, nunc nisl aliquet nunc, eget aliquam nisl nisl eget nisl.</p>
                    <div class="text-center">
                        <a href="{{ route('about') }}" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-full">Learn more about us</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
