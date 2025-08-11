<?php

namespace Rephp\Examples\ChatApp;

use Rephp\Core\Component;

/**
 * Real-time Chat Application Component
 * 
 * Demonstrates:
 * - Real-time communication
 * - Multi-user state synchronization
 * - WebSocket messaging
 * - User session management
 */
class ChatComponent extends Component
{
    protected array $state = [
        'messages' => [],
        'currentMessage' => '',
        'username' => '',
        'isConnected' => false,
        'users' => []
    ];

    public function render(): string
    {
        if (!$this->state['isConnected']) {
            return $this->renderLoginForm();
        }

        return $this->renderChatInterface();
    }

    private function renderLoginForm(): string
    {
        return "
            <div class='chat-login'>
                <h2>Join Chat</h2>
                <form onsubmit='joinChat(event)'>
                    <input type='text' 
                           value='{$this->state['username']}' 
                           oninput='updateUsername(this.value)'
                           placeholder='Enter your username' 
                           class='username-input' 
                           required />
                    <button type='submit'>Join Chat</button>
                </form>
            </div>
        ";
    }

    private function renderChatInterface(): string
    {
        $messagesHtml = '';
        foreach ($this->state['messages'] as $message) {
            $timestamp = date('H:i', $message['timestamp']);
            $isOwnMessage = $message['username'] === $this->state['username'];
            $messageClass = $isOwnMessage ? 'own-message' : 'other-message';
            
            $messagesHtml .= "
                <div class='message {$messageClass}'>
                    <div class='message-header'>
                        <span class='username'>{$message['username']}</span>
                        <span class='timestamp'>{$timestamp}</span>
                    </div>
                    <div class='message-content'>{$message['content']}</div>
                </div>
            ";
        }

        $usersHtml = '';
        foreach ($this->state['users'] as $user) {
            $usersHtml .= "<li class='user-item'>{$user}</li>";
        }

        return "
            <div class='chat-app'>
                <div class='chat-header'>
                    <h2>Chat Room</h2>
                    <span class='user-count'>{$this->getUserCount()} users online</span>
                </div>
                
                <div class='chat-main'>
                    <div class='chat-messages' id='messages'>
                        {$messagesHtml}
                    </div>
                    
                    <div class='chat-sidebar'>
                        <h3>Online Users</h3>
                        <ul class='users-list'>
                            {$usersHtml}
                        </ul>
                    </div>
                </div>
                
                <form onsubmit='sendMessage(event)' class='message-form'>
                    <input type='text' 
                           value='{$this->state['currentMessage']}' 
                           oninput='updateCurrentMessage(this.value)'
                           placeholder='Type your message...' 
                           class='message-input' />
                    <button type='submit'>Send</button>
                </form>
            </div>
        ";
    }

    public function updateUsername(string $username): void
    {
        $this->state['username'] = trim($username);
    }

    public function joinChat(): void
    {
        if (!empty($this->state['username'])) {
            $this->state['isConnected'] = true;
            
            // Add user to online users list
            if (!in_array($this->state['username'], $this->state['users'])) {
                $this->state['users'][] = $this->state['username'];
            }
            
            // Add system message
            $this->addSystemMessage("{$this->state['username']} joined the chat");
            
            // Broadcast to other users
            $this->broadcastUserJoined();
        }
    }

    public function updateCurrentMessage(string $message): void
    {
        $this->state['currentMessage'] = $message;
    }

    public function sendMessage(): void
    {
        $message = trim($this->state['currentMessage']);
        if (!empty($message) && $this->state['isConnected']) {
            $messageData = [
                'username' => $this->state['username'],
                'content' => $message,
                'timestamp' => time(),
                'type' => 'user'
            ];
            
            $this->state['messages'][] = $messageData;
            $this->state['currentMessage'] = '';
            
            // Broadcast message to all users
            $this->broadcastMessage($messageData);
        }
    }

    public function leaveChat(): void
    {
        if ($this->state['isConnected']) {
            // Remove user from online users
            $this->state['users'] = array_filter(
                $this->state['users'], 
                fn($user) => $user !== $this->state['username']
            );
            
            // Add system message
            $this->addSystemMessage("{$this->state['username']} left the chat");
            
            // Reset state
            $this->state['isConnected'] = false;
            $this->state['username'] = '';
            
            // Broadcast user left
            $this->broadcastUserLeft();
        }
    }

    private function addSystemMessage(string $message): void
    {
        $this->state['messages'][] = [
            'username' => 'System',
            'content' => $message,
            'timestamp' => time(),
            'type' => 'system'
        ];
    }

    private function getUserCount(): int
    {
        return count($this->state['users']);
    }

    private function broadcastMessage(array $messageData): void
    {
        // This would integrate with the WebSocket server to broadcast
        // to all connected clients in a real implementation
        $this->emit('message_broadcast', $messageData);
    }

    private function broadcastUserJoined(): void
    {
        $this->emit('user_joined', [
            'username' => $this->state['username'],
            'users' => $this->state['users']
        ]);
    }

    private function broadcastUserLeft(): void
    {
        $this->emit('user_left', [
            'username' => $this->state['username'],
            'users' => $this->state['users']
        ]);
    }

    // Handle incoming broadcasts from other users
    public function onMessageReceived(array $messageData): void
    {
        $this->state['messages'][] = $messageData;
    }

    public function onUserJoined(array $userData): void
    {
        if (!in_array($userData['username'], $this->state['users'])) {
            $this->state['users'][] = $userData['username'];
            $this->addSystemMessage("{$userData['username']} joined the chat");
        }
    }

    public function onUserLeft(array $userData): void
    {
        $this->state['users'] = array_filter(
            $this->state['users'], 
            fn($user) => $user !== $userData['username']
        );
        $this->addSystemMessage("{$userData['username']} left the chat");
    }
}