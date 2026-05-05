<div>
    <div id="typing-indicator" style="display: none;">
        <div class="spinner"></div>
        <span>Typing...</span>
    </div>
    <input type="text" wire:model="message" wire:keydown="startTyping" wire:keyup="stopTyping">
</div>
