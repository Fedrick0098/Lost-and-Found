package tz.ac.rucu.lostfound

import org.json.JSONObject
import java.net.CookieManager
import java.net.URI
import java.net.CookiePolicy
import java.net.HttpURLConnection
import java.net.URL

/** Session-cookie and CSRF-aware client for the existing PHP API. */
class ApiClient(baseUrl: String) {
    private val root = baseUrl.trim().trimEnd('/')
    private var csrfToken: String? = null

    /**
     * Production requests must use HTTPS.
     * Plain HTTP is allowed only for local development servers.
     */
    private fun validateApiUrl() {
        val apiUri = try {
            URI(root)
        } catch (_: Exception) {
            throw IllegalArgumentException("Anwani ya API si sahihi.")
        }

        val scheme = apiUri.scheme?.lowercase()
        val host = apiUri.host?.lowercase()
        val usesHttps = scheme == "https"
        val usesAllowedLocalHttp = scheme == "http" && host in setOf(
            "10.0.2.2",
            "localhost",
            "127.0.0.1"
        )

        require(apiUri.rawUserInfo == null && (usesHttps || usesAllowedLocalHttp)) {
            "Tumia HTTPS. HTTP inaruhusiwa kwa localhost wakati wa majaribio pekee."
        }
    }

    companion object {
        private const val CONNECTION_TIMEOUT_MS = 15_000
        private const val READ_TIMEOUT_MS = 20_000
        private const val UPLOAD_CONNECTION_TIMEOUT_MS = 20_000
        private const val UPLOAD_READ_TIMEOUT_MS = 30_000
        private const val MAX_ATTACHMENT_BYTES = 5 * 1024 * 1024

        private val SUPPORTED_IMAGE_TYPES = setOf(
            "image/jpeg",
            "image/png",
            "image/webp"
        )

        @Suppress("unused")
        private val cookies = CookieManager().apply {
            setCookiePolicy(CookiePolicy.ACCEPT_ORIGINAL_SERVER)
        }.also { java.net.CookieHandler.setDefault(it) }
    }

    fun login(email: String, password: String): JSONObject {
        val token = getCsrfToken()
        val body = JSONObject().put("email", email.trim()).put("password", password)
        val data = request("POST", "/api/auth/login", body, token)
        csrfToken = data.optString("csrf_token", token)
        return data.optJSONObject("user")
            ?: throw IllegalStateException("Majibu ya login hayana taarifa za mtumiaji.")
    }

    fun currentUser(): JSONObject = request("GET", "/api/auth/me").optJSONObject("user")
        ?: throw IllegalStateException("Akaunti haijapatikana.")

    fun loadStudentReports() =
        list(request("GET", "/api/reports/mine").optJSONArray("reports"))

    fun loadStudentMatches() =
        list(request("GET", "/api/matches/mine").optJSONArray("matches"))

    fun loadAdminReports() =
        list(request("GET", "/api/officer/reports").optJSONArray("reports"))

    fun loadAdminMatches() =
        list(request("GET", "/api/officer/matches").optJSONArray("matches"))

    fun loadCategories() =
        list(request("GET", "/api/reports/categories").optJSONArray("categories"))

    fun loadNotifications() =
        list(request("GET", "/api/notifications").optJSONArray("notifications"))

    fun loadGroups() =
        list(request("GET", "/api/groups").optJSONArray("groups"))

    fun loadCourses() =
        list(request("GET", "/api/courses").optJSONArray("courses"))
    fun createPlatformGroup(name: String, description: String, courseId: Int?): JSONObject {
        val body = JSONObject().put("name", name.trim()).put("description", description.trim())
        body.put("course_id", courseId ?: JSONObject.NULL)
        return request("POST", "/api/admin/groups", body, csrfToken ?: getCsrfToken())
    }
    fun deletePlatformGroup(groupId: Int) = request("DELETE", "/api/admin/groups/$groupId", JSONObject(), csrfToken ?: getCsrfToken())
    fun loadPlatformGroupMembers(groupId: Int) = request("GET", "/api/admin/groups/$groupId/members")
    fun addPlatformGroupMember(groupId: Int, userId: Int) = request(
        "POST", "/api/admin/groups/$groupId/members", JSONObject().put("user_id", userId), csrfToken ?: getCsrfToken()
    )
    fun removePlatformGroupMember(groupId: Int, userId: Int) = request(
        "DELETE", "/api/admin/groups/$groupId/members/$userId", JSONObject(), csrfToken ?: getCsrfToken()
    )
    fun loadGroupReports(groupId: Int) = list(request("GET", "/api/groups/$groupId/reports").optJSONArray("reports"))
    fun loadClaims() = list(request("GET", "/api/claims/mine").optJSONArray("claims"))
    fun loadAdminClaims() = list(request("GET", "/api/officer/claims").optJSONArray("claims"))
    fun loadAdminClaim(claimId: Int) = request("GET", "/api/officer/claims/$claimId").optJSONObject("claim")
        ?: throw IllegalStateException("Claim haijapatikana.")
    fun decideAdminClaim(claimId: Int, decision: String, reason: String): JSONObject {
        val body = JSONObject().put("status", decision).put("decision_reason", reason.trim().ifBlank { JSONObject.NULL })
        return request("PATCH", "/api/officer/claims/$claimId/decision", body, csrfToken ?: getCsrfToken())
    }
    fun recordHandover(claimId: Int, notes: String): JSONObject {
        val body = JSONObject().put("notes", notes.trim().ifBlank { JSONObject.NULL })
        return request("POST", "/api/officer/claims/$claimId/handover", body, csrfToken ?: getCsrfToken())
    }

    fun markNotificationRead(notificationId: Int) =
        request("PATCH", "/api/notifications/$notificationId/read", JSONObject(), csrfToken ?: getCsrfToken())

    fun createClaim(matchId: Int, message: String): JSONObject {
        val body = JSONObject().put("match_id", matchId).put("message", message)
        return request("POST", "/api/claims", body, csrfToken ?: getCsrfToken())
    }

    fun uploadReportAttachment(reportId: Int, bytes: ByteArray, mimeType: String, fileName: String): JSONObject {
        require(reportId > 0) { "Namba ya ripoti si sahihi." }
        require(bytes.isNotEmpty() && bytes.size <= MAX_ATTACHMENT_BYTES) { "Picha isiwe zaidi ya MB 5." }
        require(mimeType in SUPPORTED_IMAGE_TYPES) { "Tumia JPG, PNG au WEBP." }
        validateApiUrl()
        val token = csrfToken ?: getCsrfToken()
        val boundary = "----RUCU${java.util.UUID.randomUUID().toString().replace("-", "")}"
        val safeName = fileName.replace(Regex("[^A-Za-z0-9._-]"), "_").take(100).ifBlank { "picha" }
        val connection = (URL("$root/api/reports/$reportId/attachments").openConnection() as HttpURLConnection).apply {
            requestMethod = "POST"
            instanceFollowRedirects = false
            connectTimeout = UPLOAD_CONNECTION_TIMEOUT_MS
            readTimeout = UPLOAD_READ_TIMEOUT_MS
            doOutput = true
            setRequestProperty("Accept", "application/json")
            setRequestProperty("Content-Type", "multipart/form-data; boundary=$boundary")
            setRequestProperty("X-CSRF-Token", token)
        }
        try {
            connection.outputStream.use { output ->
                output.write("--$boundary\r\n".toByteArray())
                output.write("Content-Disposition: form-data; name=\"image\"; filename=\"$safeName\"\r\n".toByteArray())
                output.write("Content-Type: $mimeType\r\n\r\n".toByteArray())
                output.write(bytes)
                output.write("\r\n--$boundary--\r\n".toByteArray())
            }
            val status = connection.responseCode
            val stream = if (status in 200..299) connection.inputStream else connection.errorStream
            val raw = stream?.bufferedReader(Charsets.UTF_8)?.use { it.readText() }.orEmpty()
            val payload = try { JSONObject(raw) } catch (_: Exception) {
                throw IllegalStateException("Server imerudisha majibu yasiyo sahihi (HTTP $status).")
            }
            if (status !in 200..299 || !payload.optBoolean("success", false)) {
                if (status == 419) csrfToken = null
                throw IllegalStateException(payload.optString("message", "Picha haikupakiwa (HTTP $status)."))
            }
            return payload.optJSONObject("data") ?: JSONObject()
        } finally {
            connection.disconnect()
        }
    }

    /** Fetches a protected report image using the signed-in session cookie. */
    fun downloadReportAttachment(reportId: Int, attachmentId: Int): ByteArray {
        require(reportId > 0 && attachmentId > 0) { "Namba ya picha si sahihi." }
        validateApiUrl()

        val connection = (URL("$root/api/reports/$reportId/attachments/$attachmentId")
            .openConnection() as HttpURLConnection).apply {
            requestMethod = "GET"
            instanceFollowRedirects = false
            connectTimeout = CONNECTION_TIMEOUT_MS
            readTimeout = READ_TIMEOUT_MS
            setRequestProperty("Accept", SUPPORTED_IMAGE_TYPES.joinToString(", "))
        }

        try {
            val responseCode = connection.responseCode
            if (responseCode !in 200..299) {
                val message = connection.errorStream?.bufferedReader(Charsets.UTF_8)
                    ?.use { it.readText() }
                    ?.let { raw -> runCatching { JSONObject(raw).optString("message") }.getOrNull() }
                    .orEmpty()
                throw IllegalStateException(
                    message.ifBlank { "Picha haikupatikana (HTTP $responseCode)." }
                )
            }

            val contentType = connection.contentType.orEmpty().substringBefore(';').trim()
            require(contentType in SUPPORTED_IMAGE_TYPES) {
                "Server haikurudisha faili la picha linalotambulika."
            }

            val bytes = connection.inputStream.use { it.readBytes() }
            require(bytes.isNotEmpty() && bytes.size <= MAX_ATTACHMENT_BYTES) {
                "Ukubwa wa picha haukubaliki."
            }
            return bytes
        } finally {
            connection.disconnect()
        }
    }

    fun createReport(body: JSONObject): JSONObject {
        val token = csrfToken ?: getCsrfToken()
        return request("POST", "/api/reports", body, token)
    }

    fun logout() {
        val token = csrfToken ?: getCsrfToken()
        request("POST", "/api/auth/logout", JSONObject(), token)
        csrfToken = null
    }

    private fun getCsrfToken(): String {
        val token = request("GET", "/api/auth/csrf").optString("csrf_token")
        check(token.isNotBlank()) { "Server haijatoa CSRF token." }
        csrfToken = token
        return token
    }

    private fun request(
        method: String,
        path: String,
        body: JSONObject? = null,
        csrf: String? = null
    ): JSONObject {
        validateApiUrl()
        val connection = (URL(root + path).openConnection() as HttpURLConnection).apply {
            requestMethod = method
            instanceFollowRedirects = false
            connectTimeout = CONNECTION_TIMEOUT_MS
            readTimeout = READ_TIMEOUT_MS
            setRequestProperty("Accept", "application/json")
            if (body != null) {
                doOutput = true
                setRequestProperty("Content-Type", "application/json; charset=utf-8")
            }
            if (csrf != null) setRequestProperty("X-CSRF-Token", csrf)
        }
        try {
            if (body != null) {
                connection.outputStream.use { it.write(body.toString().toByteArray(Charsets.UTF_8)) }
            }
            val status = connection.responseCode
            val stream = if (status in 200..299) connection.inputStream else connection.errorStream
            val raw = stream?.bufferedReader(Charsets.UTF_8)?.use { it.readText() }.orEmpty()
            val payload = try { JSONObject(raw) } catch (_: Exception) {
                throw IllegalStateException("Server imerudisha majibu yasiyo sahihi (HTTP $status).")
            }
            if (status !in 200..299 || !payload.optBoolean("success", false)) {
                if (status == 419) csrfToken = null
                throw IllegalStateException(payload.optString("message", "Ombi halijakamilika (HTTP $status)."))
            }
            return payload.optJSONObject("data") ?: JSONObject()
        } finally {
            connection.disconnect()
        }
    }

    private fun list(array: org.json.JSONArray?) =
        if (array == null) emptyList() else (0 until array.length()).mapNotNull { array.optJSONObject(it) }
}
