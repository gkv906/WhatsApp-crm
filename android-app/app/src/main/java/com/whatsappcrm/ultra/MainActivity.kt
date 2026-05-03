package com.whatsappcrm.ultra

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.lifecycle.viewmodel.compose.viewModel
import com.whatsappcrm.ultra.ui.auth.AuthViewModel
import com.whatsappcrm.ultra.ui.auth.LoginScreen
import com.whatsappcrm.ultra.ui.chat.ChatScreen
import com.whatsappcrm.ultra.ui.dashboard.DashboardScreen
import com.whatsappcrm.ultra.ui.inbox.InboxScreen
import com.whatsappcrm.ultra.network.Conversation
import com.whatsappcrm.ultra.network.Customer
import com.whatsappcrm.ultra.network.Message

enum class Screen { Login, Dashboard, Inbox, Chat }

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        
        setContent {
            MaterialTheme {
                Surface(
                    modifier = Modifier.fillMaxSize(),
                    color = MaterialTheme.colorScheme.background
                ) {
                    var currentScreen by remember { mutableStateOf(Screen.Login) }
                    var currentChatId by remember { mutableStateOf("") }
                    var currentChatName by remember { mutableStateOf("") }

                    when (currentScreen) {
                        Screen.Login -> {
                            val authViewModel: AuthViewModel = viewModel()
                            LoginScreen(
                                onLoginSuccess = { currentScreen = Screen.Dashboard },
                                viewModel = authViewModel
                            )
                        }
                        Screen.Dashboard -> {
                            DashboardScreen(
                                onNavigateToInbox = { currentScreen = Screen.Inbox },
                                onNavigateToOrders = { /* Handle Order Navigation */ }
                            )
                        }
                        Screen.Inbox -> {
                            val mockConversations = listOf(
                                Conversation("1", "open", Customer("c1", "Rahul Sharma", "+919876543210"), 2),
                                Conversation("2", "pending", Customer("c2", "Priya Patel", "+919876543211"), 0)
                            )
                            InboxScreen(
                                conversations = mockConversations,
                                onChatClick = { id, name -> 
                                    currentChatId = id
                                    currentChatName = name
                                    currentScreen = Screen.Chat 
                                }
                            )
                        }
                        Screen.Chat -> {
                            val mockMessages = listOf(
                                Message("m1", "outgoing", "Hi Rahul, your order is shipped!", "delivered", ""),
                                Message("m2", "incoming", "Can you send the tracking link?", "read", "")
                            )
                            ChatScreen(
                                customerName = currentChatName,
                                messages = mockMessages,
                                onSendMessage = { text -> 
                                    println("Sending message: $text to $currentChatId")
                                }
                            )
                        }
                    }
                }
            }
        }
    }
}
