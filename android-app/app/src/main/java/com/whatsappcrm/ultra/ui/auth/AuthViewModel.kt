package com.whatsappcrm.ultra.ui.auth

import androidx.lifecycle.ViewModel
import com.whatsappcrm.ultra.network.ApiClient
import com.whatsappcrm.ultra.network.LoginRequest
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow

sealed class AuthState {
    object Idle : AuthState()
    object Loading : AuthState()
    object Success : AuthState()
    data class Error(val message: String) : AuthState()
}

class AuthViewModel : ViewModel() {
    private val _authState = MutableStateFlow<AuthState>(AuthState.Idle)
    val authState: StateFlow<AuthState> = _authState

    suspend fun login(email: String, password: String): Boolean {
        _authState.value = AuthState.Loading
        try {
            val response = ApiClient.apiService.login(LoginRequest(email, password))
            if (response.isSuccessful && response.body()?.success == true) {
                // Save Token
                ApiClient.authToken = response.body()?.data?.token
                _authState.value = AuthState.Success
                return true
            } else {
                _authState.value = AuthState.Error(response.body()?.message ?: "Login Failed")
                return false
            }
        } catch (e: Exception) {
            _authState.value = AuthState.Error("Network Error: ${e.message}")
            return false
        }
    }
}
