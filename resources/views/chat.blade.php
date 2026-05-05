<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>Chat</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,600&display=swap" rel="stylesheet" />

        @livewireStyles
    </head>
    <body class="antialiased" style="background-color: #0B141A;">
        <livewire:chat />
        <div id="typing-indicator" style="display: none; color: white;">Someone is typing...</div>
        @livewireScripts
        <script>
            const typingIndicator = document.getElementById('typing-indicator');
            const channel = Echo.private('chat');

            channel.listenForWhisper('typing', (e) => {
                typingIndicator.style.display = 'block';
            });

            channel.listenForWhisper('stop-typing', (e) => {
                typingIndicator.style.display = 'none';
            });
        </script>
    </body>
</html>
