package com.whatsappcrm.ultra.network

import retrofit2.Response
import retrofit2.http.Body
import retrofit2.http.GET
import retrofit2.http.POST
import retrofit2.http.Path
import retrofit2.http.Query

// Shared Data Models
data class ApiResponse<T>(val success: Boolean, val data: T?, val message: String?)
data class LoginRequest(val email: String, val password: String)
data class LoginResponse(val user: User, val token: String)
data class User(val id: String, val name: String, val email: String, val role: String)
data class Conversation(val id: String, val status: String, val customer: Customer, val unread_count: Int)
data class Customer(val id: String, val profile_name: String, val phone_number: String)
data class Message(val id: String, val direction: String, val body: String, val status: String, val created_at: String)
data class SendReplyRequest(val body: String, val type: String = "text")

interface CrmApiService {

    @POST("api/login")
    suspend fun login(@Body request: LoginRequest): Response<ApiResponse<LoginResponse>>

    @GET("api/inbox")
    suspend fun getInbox(@Query("status") status: String = "all"): Response<ApiResponse<List<Conversation>>>

    @GET("api/inbox/{id}")
    suspend fun getMessages(@Path("id") conversationId: String): Response<ApiResponse<Map<String, Any>>>

    @POST("api/inbox/{id}/reply")
    suspend fun sendReply(
        @Path("id") conversationId: String,
        @Body request: SendReplyRequest
    ): Response<ApiResponse<Message>>
}
