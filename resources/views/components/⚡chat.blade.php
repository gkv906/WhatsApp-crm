@php
use Livewire\Component;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Carbon;
use Livewire\WithFileUploads;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

new class extends Component
{
    use WithFileUploads;

    public $messages = [];
    public $newMessage = '';
    public $conversations;
    public $selectedConversation;
    public $searchTerm = '';
    public $messageSearchTerm = '';
    public $friendIsTyping = false;
    public $isOnline = true; // Mocked
    public $lastSeen;
    public $attachment;
    public $replyingTo = null;
    public $editingMessageId = null;
    public $editingMessageText = '';
    public $forwardingMessageId = null;
    public $quickReplies = [];
    public $labels = [];
    public $businessProfile = [];

    protected $listeners = ['incomingMessage', 'showFriendTyping', 'hideFriendTyping', 'updateMessageStatus', 'userJoined', 'userLeft', 'messageUpdated', 'messageDeleted', 'messageReacted'];

    public function mount()
    {
        // In a real application, you would fetch this data from your database.
        $this->businessProfile = [
            'name' => 'Innovate Inc.',
            'description' => 'Pioneering the future of technology and innovation. We are committed to excellence and customer satisfaction.',
            'avatar' => 'https://i.pravatar.cc/150?u=business',
            'address' => '123 Tech Avenue, Silicon Valley, CA 94043',
            'email' => 'contact@innovateinc.com',
            'website' => 'www.innovateinc.com',
        ];
        
        $this->labels = [
            ['name' => 'New Lead', 'color' => 'blue'],
            ['name' => 'Support', 'color' => 'green'],
            ['name' => 'Important', 'color' => 'red'],
            ['name' => 'Follow Up', 'color' => 'yellow'],
        ];

        $this->quickReplies = [
            ['name' => '/greeting', 'text' => 'Hello! Thank you for contacting us. How can we help you today?'],
            ['name' => '/hours', 'text' => 'Our business hours are Monday to Friday, 9 AM to 5 PM.'],
            ['name' => '/thanks', 'text' => 'You\'re welcome! Is there anything else I can help with?'],
            ['name' => '/support', 'text' => 'We have received your support request and will get back to you shortly.'],
        ];
        
        $this->conversations = [
            ['id' => 1, 'contact_id' => 2, 'name' => 'John Doe', 'avatar' => 'https://i.pravatar.cc/150?u=john', 'last_seen' => '10 minutes ago', 'labels' => ['New Lead'], 'last_message' => 'Hey! Doing great. Thanks!', 'unread_count' => 0],
            ['id' => 2, 'contact_id' => 3, 'name' => 'Jane Smith', 'avatar' => 'https://i.pravatar.cc/150?u=jane', 'last_seen' => 'yesterday', 'labels' => ['Support', 'Important'], 'last_message' => 'I have a question about my order.', 'unread_count' => 2],
            ['id' => 3, 'contact_id' => 4, 'name' => 'Peter Jones', 'avatar' => 'https://i.pravatar.cc/150?u=peter', 'last_seen' => 'online', 'labels' => [], 'last_message' => 'Perfect, thanks!', 'unread_count' => 0],
        ];

        $this->messages = [
            ['id' => 1, 'user' => 'You', 'text' => 'Hi there! 👋 Just checking in on our last conversation.', 'status' => 'read', 'type' => 'text', 'reactions' => ['👍' => ['John Doe']], 'edited' => false, 'replying_to' => null, 'timestamp' => now()->subMinutes(10)->toDateTimeString()],
            ['id' => 2, 'user' => 'John Doe', 'text' => 'Hey! Doing great. Thanks for checking in. 👍', 'status' => 'read', 'type' => 'text', 'reactions' => ['❤️' => ['You']], 'edited' => false, 'replying_to' => null, 'timestamp' => now()->subMinutes(5)->toDateTimeString()],
            ['id' => 3, 'user' => 'You', 'text' => 'Can you send me that file again?', 'status' => 'delivered', 'type' => 'text', 'reactions' => [], 'edited' => false, 'replying_to' => null, 'timestamp' => now()->subMinutes(2)->toDateTimeString()],
            ['id' => 4, 'user' => 'John Doe', 'text' => null, 'status' => 'read', 'type' => 'file', 'url' => '#', 'filename' => 'project_brief.pdf', 'reactions' => [], 'edited' => false, 'replying_to' => null, 'timestamp' => now()->subMinutes(1)->toDateTimeString()],
        ];

        $this->selectConversation(1);
    }

    public function sendMessage()
    {
        if (empty($this->newMessage) && !$this->attachment) {
            return;
        }

        $messageId = count($this->messages) + 1;
        $type = 'text';
        $url = null;
        $filename = null;

        if ($this->attachment) {
            $path = $this->attachment->store('attachments', 'public');
            $url = Storage::url($path);
            $filename = $this->attachment->getClientOriginalName();
            $type = Str::startsWith($this->attachment->getMimeType(), 'image') ? 'image' : 'file';
        }
        
        $newMessageData = [
            'id' => $messageId,
            'user' => 'You',
            'text' => $this->newMessage,
            'status' => 'sent',
            'type' => $type,
            'url' => $url,
            'filename' => $filename,
            'replying_to' => $this->replyingTo,
            'reactions' => [],
            'edited' => false,
            'timestamp' => now()->toDateTimeString(),
        ];

        $this->messages[] = $newMessageData;
        
        $convKey = array_search($this->selectedConversation['id'], array_column($this->conversations, 'id'));
        $this->conversations[$convKey]['last_message'] = Str::limit($this->newMessage ?? $filename, 20);

        // In a real app, you would use broadcasting.
        // broadcast(new \App\Events\MessageSent($newMessageData, $this->selectedConversation['id']))->toOthers();
        
        $this->reset('newMessage', 'attachment', 'replyingTo');
    }
    
    public function selectConversation($conversationId)
    {
        $this->selectedConversation = collect($this->conversations)->firstWhere('id', $conversationId);
        $this->lastSeen = $this->selectedConversation['last_seen'];
        // In a real app, you would load messages for this conversation from the database
        // $this->messages = Message::where('conversation_id', $conversationId)->get()->toArray();
    }

    public function toggleLabel($labelName)
    {
        $convKey = array_search($this->selectedConversation['id'], array_column($this->conversations, 'id'));
        $labelKey = array_search($labelName, $this->conversations[$convKey]['labels']);

        if ($labelKey === false) {
            $this->conversations[$convKey]['labels'][] = $labelName;
        } else {
            unset($this->conversations[$convKey]['labels'][(int)$labelKey]);
            $this->conversations[$convKey]['labels'] = array_values($this->conversations[$convKey]['labels']);
        }
        $this->selectedConversation = $this->conversations[$convKey];
    }
    
    public function replyTo($messageId) { $this->replyingTo = collect($this->messages)->firstWhere('id', $messageId); }
    public function cancelReply() { $this->replyingTo = null; }

    public function editMessage($messageId) 
    {
        $message = collect($this->messages)->firstWhere('id', $messageId);
        $this->editingMessageId = $messageId;
        $this->editingMessageText = $message['text'];
    }
    
    public function saveEdit()
    {
        $messageKey = array_search($this->editingMessageId, array_column($this->messages, 'id'));
        if ($messageKey !== false) {
            $this->messages[$messageKey]['text'] = $this->editingMessageText;
            $this->messages[$messageKey]['edited'] = true;
            // broadcast(new \App\Events\MessageUpdated(...))->toOthers();
        }
        $this->cancelEdit();
    }

    public function cancelEdit()
    {
        $this->editingMessageId = null;
        $this->editingMessageText = '';
    }

    public function deleteMessage($messageId)
    {
        $messageKey = array_search($messageId, array_column($this->messages, 'id'));
        if ($messageKey !== false) {
            $this->messages[$messageKey]['text'] = 'This message was deleted';
            $this->messages[$messageKey]['type'] = 'deleted';
            $this->messages[$messageKey]['edited'] = false;
            $this->messages[$messageKey]['reactions'] = [];
            // broadcast(new \App\Events\MessageDeleted(...))->toOthers();
        }
    }

    public function reactToMessage($messageId, $reaction)
    {
        $messageKey = array_search($messageId, array_column($this->messages, 'id'));
        if($messageKey === false) return;

        $user = 'You'; // In a real app, this would be auth()->user()->name
        $reactions = $this->messages[$messageKey]['reactions'];

        // If the reaction doesn't exist, add it.
        if (!isset($reactions[$reaction])) {
            $reactions[$reaction] = [];
        }

        $userKey = array_search($user, $reactions[$reaction]);

        if ($userKey === false) {
            // Add user to reaction
            $reactions[$reaction][] = $user;
        } else {
            // Remove user from reaction
            unset($reactions[$reaction][$userKey]);
            if (empty($reactions[$reaction])) {
                unset($reactions[$reaction]);
            }
        }
        $this->messages[$messageKey]['reactions'] = $reactions;
        // broadcast(new \App\Events\MessageReacted(...))->toOthers();
    }
    
    public function startForward($messageId) { $this->forwardingMessageId = $messageId; }
    public function cancelForward() { $this->forwardingMessageId = null; }
    public function forwardMessage($conversationId) 
    {
        $messageToForward = collect($this->messages)->firstWhere('id', $this->forwardingMessageId);
        // In a real app, you would add this message to the other conversation's message list in the DB
        // and then broadcast it.
        // For this mock, we just show an alert.
        $this->dispatchBrowserEvent('alert', ['message' => 'Message forwarded!']);
        $this->cancelForward();
    }

    // Computed Properties
    public function getFilteredConversationsProperty() 
    {
        if(empty($this->searchTerm)) {
            return $this->conversations;
        }
        return array_filter($this->conversations, function($convo) {
            return Str::contains(strtolower($convo['name']), strtolower($this->searchTerm));
        });
    }

    public function getFilteredMessagesProperty() 
    {
        if(empty($this->messageSearchTerm)) {
            return $this->messages;
        }
        return array_filter($this->messages, function($msg) {
            return Str::contains(strtolower($msg['text']), strtolower($this->messageSearchTerm));
        });
    }

    public function getSharedMediaProperty() 
    {
        return collect($this->messages)->whereIn('type', ['image', 'file'])->filter(function($msg){
            return $msg['url'] != null;
        });
    }
}
@endphp

<div x-data="{
    showBusinessProfile: false,
    showContactInfo: false,
    showQuickReplies: false,
    showForwardModal: false,
    isDarkMode: false,
    quickReplySearch: '',
    messageMenuOpen: null,
    init() {
        this.isDarkMode = JSON.parse(localStorage.getItem('isDarkMode') || 'false');
        $watch('isDarkMode', value => localStorage.setItem('isDarkMode', JSON.stringify(value)))
    },
    get filteredQuickReplies() {
        if (!this.quickReplySearch || this.quickReplySearch === '/') return this.$wire.quickReplies;
        return this.$wire.quickReplies.filter(qr => qr.name.toLowerCase().includes(this.quickReplySearch.toLowerCase()));
    },
    selectQuickReply(text) {
        this.$wire.set('newMessage', text);
        this.showQuickReplies = false;
        this.quickReplySearch = '';
    },
    handleMessageInput(event) {
        const value = event.target.value;
        if (value.startsWith('/') && !this.$wire.editingMessageId) {
            this.showQuickReplies = true;
            this.quickReplySearch = value;
        } else {
            this.showQuickReplies = false;
        }
    }
}" :class="{'dark': isDarkMode}" class="h-screen antialiased text-gray-800 dark:text-gray-200">

    <div @keydown.escape.window="showForwardModal = false; showContactInfo = false; showBusinessProfile = false; messageMenuOpen = null" class="flex flex-row h-full w-full overflow-x-hidden bg-white dark:bg-gray-900">

        <!-- Sidebar -->
        <div class="flex flex-col w-80 border-r dark:border-gray-700 flex-shrink-0">
            <!-- Header -->
            <div class="flex flex-row items-center justify-between p-3 border-b dark:border-gray-700">
                <img @click="showBusinessProfile = true" src="{{ $businessProfile['avatar'] }}" alt="Your Avatar" class="w-10 h-10 rounded-full cursor-pointer"/>
                <div class="flex items-center space-x-2">
                    <button @click="isDarkMode = !isDarkMode" class="p-2 rounded-full hover:bg-gray-100 dark:hover:bg-gray-800">
                        <svg x-show="!isDarkMode" class="w-6 h-6 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"></path></svg>
                        <svg x-show="isDarkMode" class="w-6 h-6 text-yellow-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                    </button>
                </div>
            </div>

            <!-- Search -->
            <div class="p-3">
                <div class="relative">
                    <input type="text" wire:model.debounce.300ms="searchTerm" placeholder="Search conversations..." class="w-full pl-10 pr-4 py-2 border rounded-lg dark:bg-gray-800 dark:border-gray-600">
                    <svg class="w-5 h-5 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                </div>
            </div>

            <!-- Conversations -->
            <div class="flex-grow overflow-y-auto">
                @forelse($this->getFilteredConversationsProperty() as $conversation)
                    <div wire:click="selectConversation({{ $conversation['id'] }})" class="flex items-center p-3 cursor-pointer {{ $selectedConversation['id'] == $conversation['id'] ? 'bg-gray-100 dark:bg-gray-800' : 'hover:bg-gray-50 dark:hover:bg-gray-800/50' }}">
                        <img src="{{ $conversation['avatar'] }}" alt="{{ $conversation['name'] }}" class="w-12 h-12 rounded-full mr-4">
                        <div class="flex-grow">
                            <div class="flex justify-between items-center">
                                <h2 class="font-semibold">{{ $conversation['name'] }}</h2>
                                @if($conversation['unread_count'] > 0)
                                    <span class="text-xs text-white bg-green-500 rounded-full px-2 py-0.5">{{ $conversation['unread_count'] }}</span>
                                @endif
                            </div>
                            <p class="text-sm text-gray-500 dark:text-gray-400 truncate">{{ $conversation['last_message'] }}</p>
                        </div>
                        <div class="flex flex-col items-end space-y-1">
                            <div class="flex space-x-1">
                                @foreach($conversation['labels'] as $labelName)
                                    @php $labelInfo = collect($labels)->firstWhere('name', $labelName); @endphp
                                    @if($labelInfo)<span class="w-2.5 h-2.5 rounded-full bg-{{ $labelInfo['color'] }}-500"></span>@endif
                                @endforeach
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="p-4 text-center text-gray-500">No conversations found.</p>
                @endforelse
            </div>
        </div>

        <!-- Main Chat Area -->
        <div class="flex flex-col flex-auto h-full" x-show="selectedConversation">
            <!-- Header -->
            <div class="flex flex-row items-center justify-between p-3 border-b dark:border-gray-700">
                <div @click="showContactInfo = true" class="flex items-center cursor-pointer">
                    <img src="{{ $selectedConversation['avatar'] ?? '' }}" alt="{{ $selectedConversation['name'] ?? '' }}" class="w-10 h-10 rounded-full mr-3">
                    <div>
                        <h2 class="font-semibold text-lg">{{ $selectedConversation['name'] ?? '' }}</h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            @if($selectedConversation['last_seen'] == 'online')
                                <span class="text-green-500">Online</span>
                            @else
                                Last seen {{ $selectedConversation['last_seen'] ?? '' }}
                            @endif
                        </p>
                    </div>
                </div>
                <div class="flex items-center space-x-2">
                     <!-- Labels -->
                    @foreach($selectedConversation['labels'] ?? [] as $labelName)
                        @php $labelInfo = collect($labels)->firstWhere('name', $labelName); @endphp
                        @if($labelInfo) <span class="px-2 py-1 text-xs rounded-full text-white bg-{{ $labelInfo['color'] }}-500">{{ $labelName }}</span> @endif
                    @endforeach
                    <!-- Label Management -->
                    <div x-data="{ open: false }" class="relative">
                        <button @click="open = !open" class="p-2 rounded-full hover:bg-gray-100 dark:hover:bg-gray-800">
                            <svg class="w-6 h-6 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 12h.01M7 17h.01M12 7h.01M12 12h.01M12 17h.01M17 7h.01M17 12h.01M17 17h.01M5 5h14a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2z"></path></svg>
                        </button>
                        <div x-show="open" @click.outside="open = false" x-transition class="absolute right-0 mt-2 w-56 bg-white dark:bg-gray-900 rounded-lg shadow-xl z-20">
                            <div class="p-3 font-semibold text-sm border-b dark:border-gray-700">Apply Labels</div>
                            @foreach($labels as $label)
                                <a href="#" wire:click.prevent="toggleLabel('{{ $label[\'name\'] }}')" class="flex items-center justify-between px-3 py-2 hover:bg-gray-100 dark:hover:bg-gray-800">
                                    <span class="text-sm flex items-center"><span class="w-3 h-3 rounded-full mr-3 bg-{{$label[\'color\']}}-500"></span>{{ $label['name'] }}</span>
                                    @if(in_array($label['name'], $selectedConversation['labels'])) <svg class="w-5 h-5 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg> @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <!-- Messages -->
            <div id="messages" class="flex-grow p-6 overflow-y-auto" x-ref="messages">
                @forelse($this->getFilteredMessagesProperty() as $message)
                    <div class="flex items-start mb-4 group {{ $message['user'] === 'You' ? 'justify-end' : '' }}">
                        <div class="flex flex-col {{ $message['user'] === 'You' ? 'items-end' : 'items-start' }}">
                            <div class="relative max-w-xl px-4 py-2 rounded-lg shadow-md {{ $message['user'] === 'You' ? 'bg-indigo-500 text-white' : 'bg-white dark:bg-gray-700' }}">
                                <!-- Message Options -->
                                <div class="absolute top-0 opacity-0 group-hover:opacity-100 transition-opacity duration-200 {{ $message['user'] === 'You' ? 'left-0 -translate-x-full pr-2' : 'right-0 translate-x-full pl-2' }}">
                                    <div x-data="{ open: false }" class="relative">
                                        <button @click="open = !open" class="p-1 rounded-full bg-gray-200 dark:bg-gray-600 hover:bg-gray-300 dark:hover:bg-gray-500">
                                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z"></path></svg>
                                        </button>
                                        <div x-show="open" @click.outside="open = false" x-transition class="absolute z-10 w-40 bg-white dark:bg-gray-800 rounded-lg shadow-lg">
                                            <a href="#" @click.prevent="$wire.replyTo({{ $message['id'] }}); open = false" class="block px-4 py-2 text-sm hover:bg-gray-100 dark:hover:bg-gray-700">Reply</a>
                                            <a href="#" @click.prevent="$wire.startForward({{ $message['id'] }}); showForwardModal = true; open = false" class="block px-4 py-2 text-sm hover:bg-gray-100 dark:hover:bg-gray-700">Forward</a>
                                            @if($message['user'] === 'You' && $message['type'] !== 'deleted')
                                            <a href="#" @click.prevent="$wire.editMessage({{ $message['id'] }}); open = false" class="block px-4 py-2 text-sm hover:bg-gray-100 dark:hover:bg-gray-700">Edit</a>
                                            <a href="#" @click.prevent="$wire.deleteMessage({{ $message['id'] }}); open = false" class="block px-4 py-2 text-sm text-red-600 hover:bg-gray-100 dark:hover:bg-gray-700">Delete</a>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                                <!-- Replying To Preview -->
                                @if($message['replying_to'])
                                    <div class="mb-2 p-2 rounded {{ $message['user'] === 'You' ? 'bg-indigo-400' : 'bg-gray-100 dark:bg-gray-600' }}">
                                        <p class="font-bold text-sm">{{ $message['replying_to']['user'] }}</p>
                                        <p class="text-sm opacity-80">{{ Str::limit($message['replying_to']['text'] ?? 'Attachment', 50) }}</p>
                                    </div>
                                @endif

                                <!-- Message Content -->
                                @if($message['type'] === 'image' && $message['url'])
                                    <img src="{{ $message['url'] }}" class="rounded-lg max-w-xs shadow-md mb-2">
                                @elseif($message['type'] === 'file' && $message['url'])
                                    <a href="{{ $message['url'] }}" target="_blank" class="flex items-center bg-gray-200 dark:bg-gray-600 p-3 rounded-lg mb-2">
                                        <svg class="w-8 h-8 mr-3 text-gray-500 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                        <span class="dark:text-white">{{ $message['filename'] ?? 'Attachment' }}</span>
                                    </a>
                                @endif

                                @if($message['type'] === 'deleted')
                                    <em class="text-gray-400">{{ $message['text'] }}</em>
                                @else
                                    <p>{{ $message['text'] }}</p>
                                @endif

                                <!-- Timestamp and Status -->
                                <div class="text-xs pt-1 {{ $message['user'] === 'You' ? 'text-indigo-200' : 'text-gray-400' }}">
                                    <span>{{ Carbon\Carbon::parse($message['timestamp'])->format('h:i A') }}</span>
                                    @if($message['edited']) <span>(edited)</span> @endif
                                    @if($message['user'] === 'You')
                                        <span class="inline-block ml-2">
                                            <svg class="w-4 h-4 {{ $message['status'] == 'read' ? 'text-blue-400' : 'text-gray-400' }}" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"></path></svg>
                                        </span>
                                    @endif
                                </div>
                                <!-- Reactions -->
                                @if(!empty($message['reactions']))
                                    <div class="absolute -bottom-4 flex space-x-1 {{ $message['user'] === 'You' ? 'left-2' : 'right-2' }}">
                                        @foreach($message['reactions'] as $reaction => $users)
                                            <span class="bg-white dark:bg-gray-800 rounded-full px-2 py-1 text-xs shadow-md">{{ $reaction }} {{ count($users) }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="text-center text-gray-500">No messages yet.</div>
                @endforelse
            </div>

            <!-- Input Area -->
            <div class="p-4 bg-gray-50 dark:bg-gray-900/50 border-t dark:border-gray-700">
                <!-- Quick Replies Popover -->
                <div x-show="showQuickReplies" x-transition class="absolute bottom-24 w-full max-w-md bg-white dark:bg-gray-800 rounded-lg shadow-lg overflow-y-auto max-h-48 z-10">
                    <ul>
                        <template x-for="reply in filteredQuickReplies" :key="reply.name">
                            <li @click="selectQuickReply(reply.text)" class="p-3 hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer border-b dark:border-gray-600">
                                <div class="font-bold text-sm" x-text="reply.name"></div>
                                <div class="text-sm text-gray-600 dark:text-gray-400" x-text="reply.text"></div>
                            </li>
                        </template>
                    </ul>
                </div>

                @if($replyingTo)
                    <div class="bg-gray-200 dark:bg-gray-700 p-2 rounded-t-xl text-sm flex items-center justify-between">
                        <span>Replying to <strong>{{ $replyingTo['user'] }}</strong>: {{ Str::limit($replyingTo['text'] ?? 'Attachment', 40) }}</span>
                        <button wire:click="cancelReply" class="text-red-500">✖</button>
                    </div>
                @endif
                @if($editingMessageId)
                    <div class="bg-yellow-100 dark:bg-yellow-900/50 p-2 rounded-t-xl text-sm flex items-center justify-between">
                        <span>Editing message...</span>
                        <button wire:click="cancelEdit" class="text-red-500">✖</button>
                    </div>
                @endif
                @if($attachment)
                     <div class="bg-gray-200 dark:bg-gray-700 p-2 {{ !$replyingTo && !$editingMessageId ? 'rounded-t-xl' : '' }} text-sm flex items-center justify-between">
                        <span>Attachment: {{ $attachment->getClientOriginalName() }}</span>
                        <button wire:click="$set('attachment', null)" class="text-red-500">✖</button>
                    </div>
                @endif
                
                <div class="flex items-center bg-white dark:bg-gray-800 p-2 rounded-b-xl shadow">
                    <input type="file" wire:model="attachment" class="hidden" id="attachment-input">
                    <button onclick="document.getElementById('attachment-input').click()" class="p-2 rounded-full hover:bg-gray-100 dark:hover:bg-gray-700">
                        <svg class="w-6 h-6 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                    </button>
                    <input 
                        type="text" 
                        class="flex-grow bg-transparent border-none focus:ring-0 mx-2" 
                        wire:model.defer="{{ $editingMessageId ? 'editingMessageText' : 'newMessage' }}" 
                        @input.debounce.100ms="handleMessageInput($event)"
                        @keydown.enter="{{ $editingMessageId ? '$wire.saveEdit()' : '$wire.sendMessage()' }}" 
                        placeholder="{{ $editingMessageId ? 'Edit message...' : 'Type / for commands or write a message...' }}" 
                    />
                    <button wire:click="{{ $editingMessageId ? 'saveEdit' : 'sendMessage' }}" class="p-2 bg-indigo-500 text-white rounded-full hover:bg-indigo-600">
                        <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 20 20"><path d="M10.894 2.553a1 1 0 00-1.788 0l-7 14a1 1 0 001.169 1.409l5-1.428a1 1 0 00.475 0l5 1.428a1 1 0 001.17-1.408l-7-14z"></path></svg>
                    </button>
                </div>
            </div>
        </div>

        <!-- Contact Info Panel -->
        <div x-show="showContactInfo" @click.away="showContactInfo = false" class="fixed inset-y-0 right-0 w-full max-w-sm bg-white dark:bg-gray-800 shadow-xl z-20 transform"
            x-transition:enter="transition ease-out duration-300" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
            x-transition:leave="transition ease-in duration-300" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full">
            <div class="flex flex-col h-full">
                <div class="p-4 border-b dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-lg">Contact Info</h2>
                    <button @click="showContactInfo = false" class="p-2 rounded-full hover:bg-gray-100 dark:hover:bg-gray-700">&times;</button>
                </div>
                <div class="flex flex-col items-center p-6">
                    <img src="{{ $selectedConversation['avatar'] ?? '' }}" alt="{{ $selectedConversation['name'] ?? '' }}" class="w-24 h-24 rounded-full mb-2">
                    <h3 class="font-bold text-xl">{{ $selectedConversation['name'] ?? '' }}</h3>
                </div>
                <div class="flex-grow p-4 overflow-y-auto">
                    <h4 class="font-semibold mb-2">Shared Media</h4>
                     <div class="grid grid-cols-3 gap-2">
                        @forelse($this->getSharedMediaProperty() as $media)
                            @if($media['type'] === 'image')
                                <a href="{{ $media['url'] }}" target="_blank"><img src="{{ $media['url'] }}" class="rounded-lg object-cover h-24 w-full"></a>
                            @else
                                <a href="{{ $media['url'] }}" target="_blank" class="h-24 bg-gray-200 dark:bg-gray-700 rounded-lg flex items-center justify-center p-2"><svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg></a>
                            @endif
                        @empty
                            <p class="text-sm text-gray-500 col-span-3">No media shared yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <!-- Business Profile Panel -->
        <div x-show="showBusinessProfile" @click.away="showBusinessProfile = false" class="fixed inset-y-0 left-0 w-full max-w-sm bg-white dark:bg-gray-800 shadow-xl z-20 transform"
            x-transition:enter="transition ease-out duration-300" x-transition:enter-start="-translate-x-full" x-transition:enter-end="translate-x-0"
            x-transition:leave="transition ease-in duration-300" x-transition:leave-start="translate-x-0" x-transition:leave-end="-translate-x-full">
             <div class="flex flex-col h-full p-6">
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-2xl font-bold">Business Profile</h2>
                    <button @click="showBusinessProfile = false" class="p-2 rounded-full hover:bg-gray-100 dark:hover:bg-gray-700">&times;</button>
                </div>
                <div class="flex flex-col items-center">
                    <img src="{{ $businessProfile['avatar'] }}" class="w-32 h-32 rounded-full ring-4 ring-gray-300 dark:ring-gray-700">
                    <h3 class="mt-4 text-xl font-semibold">{{ $businessProfile['name'] }}</h3>
                </div>
                <div class="mt-8">
                    <h4 class="text-sm font-semibold text-gray-500 dark:text-gray-400 uppercase">About</h4>
                    <p class="mt-2">{{ $businessProfile['description'] }}</p>
                </div>
                <div class="mt-8 border-t dark:border-gray-700 pt-6">
                     <dl class="space-y-4">
                        <div><dt class="text-sm font-medium text-gray-500">Address</dt><dd class="mt-1">{{ $businessProfile['address'] }}</dd></div>
                        <div><dt class="text-sm font-medium text-gray-500">Email</dt><dd class="mt-1">{{ $businessProfile['email'] }}</dd></div>
                        <div><dt class="text-sm font-medium text-gray-500">Website</dt><dd class="mt-1"><a href="#" class="text-indigo-600 hover:underline">{{ $businessProfile['website'] }}</a></dd></div>
                    </dl>
                </div>
            </div>
        </div>

        <!-- Forward Message Modal -->
        <div x-show="showForwardModal" @click.away="showForwardModal = false" class="fixed inset-0 bg-gray-900 bg-opacity-50 flex items-center justify-center z-30" x-transition.opacity>
            <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl w-full max-w-md">
                <div class="p-4 border-b dark:border-gray-700">
                    <h3 class="font-semibold">Forward message to...</h3>
                </div>
                <div class="p-4 max-h-72 overflow-y-auto">
                    @foreach($conversations as $conversation)
                        <div wire:click="forwardMessage({{ $conversation['id'] }}); showForwardModal = false;" class="flex items-center p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer">
                            <img src="{{ $conversation['avatar'] }}" class="w-10 h-10 rounded-full mr-3">
                            <span>{{ $conversation['name'] }}</span>
                        </div>
                    @endforeach
                </div>
                 <div class="p-4 border-t dark:border-gray-700 text-right">
                    <button @click="showForwardModal = false" class="px-4 py-2 rounded-lg bg-gray-200 dark:bg-gray-600 hover:bg-gray-300 dark:hover:bg-gray-500">Cancel</button>
                </div>
            </div>
        </div>
    </div>
</div>
