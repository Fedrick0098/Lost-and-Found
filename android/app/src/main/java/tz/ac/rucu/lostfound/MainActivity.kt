package tz.ac.rucu.lostfound

import android.app.Activity
import android.app.AlertDialog
import android.Manifest
import android.content.pm.PackageManager
import android.content.ContentValues
import android.content.Intent
import android.net.Uri
import android.provider.MediaStore
import android.graphics.BitmapFactory
import android.graphics.drawable.GradientDrawable
import android.widget.ImageView
import android.graphics.Typeface
import android.os.Bundle
import android.os.Build
import android.view.View
import android.widget.Button
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.Spinner
import android.widget.ArrayAdapter
import android.widget.TextView
import org.json.JSONArray
import org.json.JSONObject
import java.util.concurrent.Executors

class MainActivity : Activity() {
    private val executor = Executors.newSingleThreadExecutor()
    private val prefs by lazy { getSharedPreferences("rucu_lost_found", MODE_PRIVATE) }
    private var api: ApiClient? = null
    private var user: JSONObject? = null
    private var language = "kisw"
    private var selectedAttachmentUri: Uri? = null
    private var pendingCameraUri: Uri? = null
    private lateinit var attachmentPreview: ImageView
    private val attachmentPickerRequest = 4102
    private val cameraRequest = 4103
    private val cameraPermissionRequest = 4104
    private lateinit var root: LinearLayout
    private lateinit var status: TextView
    private val swahili get() = language == "kisw"

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        applyWindowTheme()
        language = prefs.getString("language", "kisw")
            ?.takeIf { it == "en" || it == "kisw" } ?: "kisw"
        showLogin()
    }

    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        super.onActivityResult(requestCode, resultCode, data)
        if (requestCode == attachmentPickerRequest && resultCode == RESULT_OK) {
            selectedAttachmentUri = data?.data
            showAttachmentPreview()
            status.text = if (selectedAttachmentUri != null) {
                if (swahili) "Picha imechaguliwa. Itapakiwa pamoja na ripoti." else "Image selected. It will upload with the report."
            } else {
                if (swahili) "Hakuna picha iliyochaguliwa." else "No image selected."
            }
        } else if (requestCode == cameraRequest) {
            val capturedUri = pendingCameraUri
            pendingCameraUri = null

            if (resultCode == RESULT_OK && capturedUri != null) {
                selectedAttachmentUri = capturedUri
                showAttachmentPreview()
                status.text = if (swahili) {
                    "Picha kamili imechukuliwa na iko tayari kupakiwa."
                } else {
                    "Full-resolution photo captured and ready to upload."
                }
            } else {
                capturedUri?.let { contentResolver.delete(it, null, null) }
                status.text = if (swahili) "Upigaji picha umeghairiwa." else "Camera capture was cancelled."
            }
        }
    }


    override fun onRequestPermissionsResult(
        requestCode: Int,
        permissions: Array<out String>,
        grantResults: IntArray
    ) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)

        if (requestCode == cameraPermissionRequest) {
            if (grantResults.firstOrNull() == PackageManager.PERMISSION_GRANTED) {
                launchCameraCapture()
            } else {
                status.text = if (swahili) {
                    "Ruhusa ya kuhifadhi picha inahitajika kwenye Android ya zamani."
                } else {
                    "Storage permission is required for camera capture on older Android versions."
                }
            }
        }
    }

    override fun onDestroy() {
        executor.shutdown()
        super.onDestroy()
    }

    private fun showLogin() {
        root = page()
        addBrand(root)
        root.addView(label(if (swahili) "Karibu RUCU Lost & Found" else "Welcome to RUCU Lost & Found", 24, true))
        root.addView(label(if (swahili) "Ingia kwa kutumia akaunti yako ya chuo." else "Sign in with your university account.", 14))
        val configuredServer = BuildConfig.API_BASE_URL.trim().trimEnd('/')
            .ifBlank { prefs.getString("api_url", "").orEmpty().trim().trimEnd('/') }
        val server = field("API URL, mfano https://your-domain.com").apply {
            setText(if (configuredServer.isNotBlank()) configuredServer else prefs.getString("api_url", ""))
            if (configuredServer.isNotBlank()) visibility = View.GONE
        }
        if (configuredServer.isNotBlank()) {
            root.addView(label(
                if (swahili) "Huduma ya RUCU imewekwa tayari." else "RUCU service is configured.",
                12
            ))
        }
        val email = field(if (swahili) "Barua pepe" else "Email").apply { inputType = 33 }
        val password = field(if (swahili) "Nenosiri" else "Password").apply { inputType = 129 }
        if (configuredServer.isBlank()) root.addView(server)
        root.addView(email); root.addView(password)
        status = label("", 13)
        root.addView(status)
        root.addView(button(if (swahili) "Ingia" else "Sign in") {
            val url = if (configuredServer.isNotBlank()) configuredServer
                else server.text.toString().trim().trimEnd('/')
            if (url.isBlank() || email.text.isBlank() || password.text.isBlank()) {
                status.text = if (swahili) {
                    "Jaza barua pepe na nenosiri. Anwani ya huduma bado haijawekwa."
                } else {
                    "Enter email and password. The service address is not configured yet."
                }
                return@button
            }
            prefs.edit().putString("api_url", url).apply()
            api = ApiClient(url)
            val emailValue = email.text.toString()
            val passwordValue = password.text.toString()
            busy(true)
            runApi({ api!!.login(emailValue, passwordValue) }) { signedIn ->
                user = signedIn
                showDashboard()
            }
        })
        root.addView(button(if (swahili) "English" else "Kiswahili") {
            language = if (swahili) "en" else "kisw"
            prefs.edit().putString("language", language).apply()
            showLogin()
        })
        setContentView(wrap(root))
    }

    private fun showDashboard() {
        val account = user ?: return showLogin()
        root = page()
        addBrand(root)
        val name = account.optString("full_name", "RUCU Member")
        val role = account.optString("role", "student")
        root.addView(label(if (swahili) "Habari, $name" else "Hello, $name", 23, true))
        root.addView(label(
            when {
                swahili && role == "admin" -> "MSIMAMIZI"
                swahili -> "MWANAFUNZI"
                role == "admin" -> "ADMIN"
                else -> "STUDENT"
            },
            12,
            true
        ))
        status = label("", 13); root.addView(status)
        root.addView(button(if (swahili) "Ripoti zangu" else "My reports") { loadReports(role) })
        if (role == "student") {
            root.addView(button(if (swahili) "Ripoti kitu" else "Create a report") { showReportForm() })
        }
        root.addView(button(if (swahili) "Ulinganifu unaowezekana" else "Possible matches") { loadMatches(role) })
        root.addView(button(if (swahili) "Makundi ya mfumo" else "Platform groups") { loadGroups() })
        if (role == "admin") {
            root.addView(button(if (swahili) "Simamia makundi" else "Manage groups") { loadAdminGroups() })
        }
        root.addView(button(if (swahili) "Arifa" else "Notifications") { loadNotifications() })
        if (role == "admin") {
            root.addView(button(if (swahili) "Uhakiki wa madai" else "Claim review") { loadAdminClaims() })
        }
        if (role == "student") {
            root.addView(button(if (swahili) "Madai yangu" else "My claims") { loadClaims() })
        }
        root.addView(button(if (swahili) "English" else "Kiswahili") {
            language = if (swahili) "en" else "kisw"
            prefs.edit().putString("language", language).apply()
            showDashboard()
        })
        root.addView(button(if (swahili) "Toka" else "Sign out") {
            busy(true)
            runApi({ api?.logout(); JSONObject() }) {
                user = null; api = null; showLogin()
            }
        })
        setContentView(wrap(root))
        loadReports(role)
    }

    private fun loadReports(role: String) {
        busy(true)
        runApi({ if (role == "admin") api!!.loadAdminReports() else api!!.loadStudentReports() }) {
            showItems(
                if (swahili) "Ripoti" else "Reports",
                it,
                reportDetailsEnabled = true
            )
        }
    }

    private fun loadMatches(role: String) {
        busy(true)
        runApi({ if (role == "admin") api!!.loadAdminMatches() else api!!.loadStudentMatches() }) { matches ->
            if (role == "admin") {
                showItems(if (swahili) "Ulinganifu wa vitu" else "Possible matches", matches)
            } else {
                showStudentMatches(matches)
            }
        }
    }

    private fun showStudentMatches(matches: List<JSONObject>) {
        root = page(); addBrand(root)
        root.addView(label(if (swahili) "Vitu vinavyoweza kufanana" else "Possible item matches", 23, true))
        root.addView(button(if (swahili) "Rudi mwanzo" else "Back to dashboard") { showDashboard() })
        if (matches.isEmpty()) {
            root.addView(label(if (swahili) "Bado hakuna ulinganifu uliopatikana." else "No possible matches found yet.", 15))
        } else matches.forEach { match ->
            val matchId = match.optInt("id")
            val foundName = match.optString("found_item_name")
            val score = match.optInt("score")
            val reviewStatus = match.optString("review_status")
            val card = LinearLayout(this).apply {
                orientation = LinearLayout.VERTICAL
                setPadding(16, 12, 16, 12)
                background = roundedBackground(AppTheme.surfaceColor, AppTheme.lineColor, 16f)
            }
            card.addView(label(foundName, 17, true))
            card.addView(label(match.optString("found_description"), 14))
            card.addView(label("${if (swahili) "Alama ya ulinganifu" else "Match score"}: $score%", 13))
            card.addView(label("${if (swahili) "Hali ya uhakiki" else "Review status"}: $reviewStatus", 12))
            if (reviewStatus == "confirmed") {
                card.addView(button(if (swahili) "Wasilisha claim" else "Submit claim") {
                    showClaimForm(matchId, foundName)
                })
            }
            root.addView(card, cardLayoutParams())
        }
        setContentView(wrap(root))
    }

    private fun showClaimForm(matchId: Int, itemName: String) {
        root = page(); addBrand(root)
        root.addView(label(if (swahili) "Wasilisha claim" else "Submit a claim", 23, true))
        root.addView(label(itemName, 17, true))
        val message = multilineField(if (swahili) "Eleza uthibitisho wa ziada (hiari)" else "Additional verification details (optional)")
        root.addView(message)
        status = label("", 13); root.addView(status)
        root.addView(button(if (swahili) "Tuma claim" else "Submit claim") {
            busy(true)
            runApi({ api!!.createClaim(matchId, message.text.toString().trim()) }) {
                status.text = if (swahili) "Claim imetumwa kwa Admin kwa uhakiki." else "Claim submitted for Admin review."
                root.addView(button(if (swahili) "Angalia madai yangu" else "View my claims") { loadClaims() })
            }
        })
        root.addView(button(if (swahili) "Ghairi" else "Cancel") { loadMatches("student") })
        setContentView(wrap(root))
    }

    private fun showItems(
        title: String,
        items: List<JSONObject>,
        reportDetailsEnabled: Boolean = false
    ) {
        root = page(); addBrand(root)
        root.addView(label(title, 23, true))
        root.addView(button(if (swahili) "Rudi mwanzo" else "Back to dashboard") { showDashboard() })
        if (items.isEmpty()) {
            root.addView(label(if (swahili) "Hakuna taarifa kwa sasa." else "Nothing to show yet.", 15))
        } else items.forEach { item ->
            val card = LinearLayout(this).apply {
                orientation = LinearLayout.VERTICAL
                setPadding(18, 14, 18, 14)
                background = roundedBackground(AppTheme.surfaceColor, AppTheme.lineColor, 16f)
            }
            val lost = item.optJSONObject("lost_report")
            val found = item.optJSONObject("found_report")
            val titleText = item.optString("item_name").ifBlank {
                lost?.optString("item_name")?.takeIf(String::isNotBlank)
                    ?: found?.optString("item_name")?.takeIf(String::isNotBlank)
                    ?: "Record #${item.optString("id")}"
            }
            card.addView(label(titleText, 17, true))
            item.optString("description").takeIf(String::isNotBlank)?.let { card.addView(label(it, 14)) }
            item.optString("status").takeIf(String::isNotBlank)?.let { card.addView(label(it.replace('_', ' '), 12)) }
            if (reportDetailsEnabled) {
                card.addView(button(if (swahili) "Angalia maelezo na picha" else "View details and photos") {
                    showReportDetails(item)
                })
            }
            root.addView(card, cardLayoutParams())
        }
        status = label("", 13); root.addView(status)
        setContentView(wrap(root))
    }

    /**
     * Displays only the fields already approved for the current report list.
     * Private ownership clues are deliberately never requested or rendered here.
     */
    private fun showReportDetails(report: JSONObject) {
        val reportId = report.optInt("id")
        if (reportId <= 0) {
            status.text = if (swahili) "Namba ya ripoti si sahihi." else "Invalid report ID."
            return
        }

        root = page()
        addBrand(root)
        root.addView(label(if (swahili) "Maelezo ya ripoti" else "Report details", 23, true))
        root.addView(button(if (swahili) "Rudi kwenye ripoti" else "Back to reports") {
            loadReports(user?.optString("role") ?: "student")
        })

        val itemName = report.optString("item_name").ifBlank {
            if (swahili) "Bidhaa isiyo na jina" else "Unnamed item"
        }
        root.addView(label(itemName, 19, true))

        addReportDetailField(root, if (swahili) "Aina" else "Type", report.optString("report_type"))
        addReportDetailField(root, if (swahili) "Kategoria" else "Category", report.optString("category"))
        addReportDetailField(root, if (swahili) "Maelezo" else "Description", report.optString("description"))
        addReportDetailField(root, if (swahili) "Rangi" else "Colour", report.optString("colour"))
        addReportDetailField(root, if (swahili) "Chapa / Model" else "Brand / Model", report.optString("brand_model"))
        addReportDetailField(root, if (swahili) "Tarehe ya tukio" else "Incident date", report.optString("incident_date"))
        addReportDetailField(root, if (swahili) "Muda wa takribani" else "Approximate time", report.optString("approximate_time"))
        addReportDetailField(root, if (swahili) "Mahali" else "Location", report.optString("location"))
        addReportDetailField(root, if (swahili) "Hali ya ripoti" else "Report status", report.optString("status").replace('_', ' '))
        addReportDetailField(root, if (swahili) "Namba ya kumbukumbu" else "Reference", report.optString("reference_code"))
        addReportDetailField(root, if (swahili) "Mtoa taarifa" else "Reported by", report.optString("reporter_name"))

        root.addView(label(if (swahili) "Picha za ushahidi" else "Evidence photos", 18, true))
        val attachmentIds = reportAttachmentIds(report)
        if (attachmentIds.isEmpty()) {
            root.addView(label(
                if (swahili) "Hakuna picha iliyoambatanishwa." else "No photos are attached to this report.",
                14
            ))
        } else {
            attachmentIds.forEach { attachmentId ->
                addReportImage(root, reportId, attachmentId)
            }
        }

        status = label("", 13)
        root.addView(status)
        setContentView(wrap(root))
    }

    private fun addReportDetailField(parent: LinearLayout, title: String, value: String) {
        if (value.isBlank() || value == "null") return
        parent.addView(label("$title: $value", 14))
    }

    private fun reportAttachmentIds(report: JSONObject): List<Int> {
        val raw = report.opt("attachments")
        val attachments = when (raw) {
            is JSONArray -> raw
            is String -> runCatching { JSONArray(raw) }.getOrNull()
            else -> null
        } ?: return emptyList()

        return (0 until attachments.length())
            .mapNotNull { index ->
                attachments.optJSONObject(index)?.optInt("id")?.takeIf { it > 0 }
            }
            .distinct()
    }

    /** Loads protected image bytes off the UI thread and decodes a memory-safe preview. */
    private fun addReportImage(parent: LinearLayout, reportId: Int, attachmentId: Int) {
        val preview = ImageView(this).apply {
            adjustViewBounds = true
            scaleType = ImageView.ScaleType.FIT_CENTER
            visibility = View.GONE
            setPadding(0, 8, 0, 12)
        }
        val loadingLabel = label(
            if (swahili) "Inapakia picha..." else "Loading photo...",
            13
        )
        parent.addView(loadingLabel)
        parent.addView(preview)

        executor.execute {
            try {
                val bytes = api?.downloadReportAttachment(reportId, attachmentId)
                    ?: throw IllegalStateException("Session is not available.")
                val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
                BitmapFactory.decodeByteArray(bytes, 0, bytes.size, bounds)
                require(bounds.outWidth > 0 && bounds.outHeight > 0) {
                    "Server returned an invalid image."
                }
                val options = BitmapFactory.Options().apply {
                    inSampleSize = ImagePreview.calculateSampleSize(bounds.outWidth, bounds.outHeight)
                }
                val bitmap = BitmapFactory.decodeByteArray(bytes, 0, bytes.size, options)
                    ?: throw IllegalStateException("Image could not be decoded.")

                runOnUiThread {
                    loadingLabel.visibility = View.GONE
                    preview.setImageBitmap(bitmap)
                    preview.visibility = View.VISIBLE
                }
            } catch (_: Exception) {
                runOnUiThread {
                    loadingLabel.text = if (swahili) {
                        "Picha haikuweza kupakiwa au huna ruhusa ya kuiona."
                    } else {
                        "Photo could not be loaded or you do not have permission to view it."
                    }
                }
            }
        }
    }

    private fun loadGroups() {
        busy(true)
        runApi({ api!!.loadGroups() }) { groups ->
            root = page(); addBrand(root)
            root.addView(label(if (swahili) "Makundi ya mfumo" else "Platform groups", 23, true))
            root.addView(button(if (swahili) "Rudi mwanzo" else "Back to dashboard") { showDashboard() })
            if (groups.isEmpty()) {
                root.addView(label(if (swahili) "Hakuna kundi ulilohusishwa nalo." else "No groups are available.", 15))
            } else groups.forEach { group ->
                val groupId = group.optInt("id")
                val title = group.optString("name")
                val details = "${group.optInt("member_count")} members • ${group.optInt("report_count")} reports"
                root.addView(button("$title  ·  $details") { loadGroupReports(groupId, title) })
            }
            setContentView(wrap(root))
        }
    }

    private fun loadGroupReports(groupId: Int, groupName: String) {
        busy(true)
        runApi({ api!!.loadGroupReports(groupId) }) { reports ->
            root = page(); addBrand(root)
            root.addView(label(groupName, 22, true))
            root.addView(button(if (swahili) "Rudi kwenye makundi" else "Back to groups") { loadGroups() })
            if (reports.isEmpty()) {
                root.addView(label(if (swahili) "Hakuna ripoti kwenye kundi hili." else "No reports in this group.", 15))
            } else reports.forEach { report ->
                val title = report.optString("item_name", "Report")
                val type = report.optString("report_type")
                val location = report.optString("location")
                val details = report.optString("description")
                val card = LinearLayout(this).apply {
                    orientation = LinearLayout.VERTICAL
                    setPadding(16, 12, 16, 12)
                    background = roundedBackground(AppTheme.surfaceColor, AppTheme.lineColor, 16f)
                }
                card.addView(label(title, 17, true))
                card.addView(label("$type · $location", 12))
                card.addView(label(details, 14))
                root.addView(card, cardLayoutParams())
            }
            setContentView(wrap(root))
        }
    }

    private fun loadAdminGroups() {
        busy(true)
        runApi({ api!!.loadGroups() }) { groups ->
            root = page(); addBrand(root)
            root.addView(label(if (swahili) "Usimamizi wa makundi" else "Group management", 23, true))
            root.addView(button(if (swahili) "Rudi mwanzo" else "Back to dashboard") { showDashboard() })
            val name = field(if (swahili) "Jina la group" else "Group name")
            val description = field(if (swahili) "Maelezo (hiari)" else "Description (optional)")
            val course = Spinner(this)
            var courseIds = listOf<Int?>(null)
            course.adapter = spinnerAdapter(listOf(if (swahili) "Chuo kizima" else "University-wide"))
            root.addView(name); root.addView(description); root.addView(course)
            runApi({ api!!.loadCourses() }) { courses ->
                val universityWideLabel = if (swahili) "Chuo kizima" else "University-wide"
                val courseLabels = courses.map { course ->
                    "${course.optString("code")} — ${course.optString("name")}"
                }
                val names = listOf(universityWideLabel) + courseLabels
                courseIds = listOf(null) + courses.map { it.optInt("id") }
                course.adapter = spinnerAdapter(names)
            }
            root.addView(button(if (swahili) "Tengeneza group" else "Create group") {
                if (name.text.trim().length < 2) {
                    status.text = if (swahili) "Jina la group liwe na angalau herufi 2." else "Group name must have at least 2 characters."
                } else {
                    busy(true)
                    val selectedCourse = courseIds.getOrNull(course.selectedItemPosition)
                    runApi({ api!!.createPlatformGroup(name.text.toString(), description.text.toString(), selectedCourse) }) {
                        loadAdminGroups()
                    }
                }
            })
            root.addView(label(if (swahili) "Makundi yaliyopo" else "Existing groups", 18, true))
            if (groups.isEmpty()) root.addView(label(if (swahili) "Hakuna group bado." else "No groups yet.", 14))
            groups.forEach { group ->
                val groupId = group.optInt("id")
                val card = LinearLayout(this).apply {
                    orientation = LinearLayout.VERTICAL
                    setPadding(16, 12, 16, 12)
                    background = roundedBackground(
                        AppTheme.surfaceColor,
                        AppTheme.lineColor,
                        16f
                    )
                }
                card.addView(label(group.optString("name"), 17, true))
                card.addView(label("${group.optInt("member_count")} members · ${group.optInt("report_count")} reports", 13))
                card.addView(button(if (swahili) "Simamia wanachama" else "Manage members") { loadAdminGroupMembers(groupId) })
                card.addView(button(if (swahili) "Futa group" else "Delete group") {
                    AlertDialog.Builder(this)
                        .setTitle(if (swahili) "Futa group?" else "Delete this group?")
                        .setMessage(
                        if (swahili) {
                            "Wanachama na viungo vya group vitaondolewa, lakini ripoti kuu zitabaki salama."
                        } else {
                            "Group memberships and feed links will be removed, but central reports will remain safe."
                        }
                    )
                        .setNegativeButton(if (swahili) "Ghairi" else "Cancel", null)
                        .setPositiveButton(if (swahili) "Futa" else "Delete") { _, _ ->
                            runApi({ api!!.deletePlatformGroup(groupId) }) { loadAdminGroups() }
                        }
                        .show()
                })
                root.addView(card, cardLayoutParams())
            }
            status = label("", 13); root.addView(status)
            setContentView(wrap(root))
            busy(false)
        }
    }

    private fun loadAdminGroupMembers(groupId: Int) {
        busy(true)
        runApi({ api!!.loadPlatformGroupMembers(groupId) }) { data ->
            val group = data.optJSONObject("group") ?: JSONObject()
            val members = data.optJSONArray("members")
            val available = data.optJSONArray("available_students")
            root = page(); addBrand(root)
            root.addView(label((if (swahili) "Wanachama: " else "Members: ") + group.optString("name"), 22, true))
            root.addView(button(if (swahili) "Rudi kwenye makundi" else "Back to groups") { loadAdminGroups() })
            val students = if (available == null) {
                emptyList()
            } else {
                (0 until available.length()).mapNotNull { index ->
                    available.optJSONObject(index)
                }
            }
            if (students.isNotEmpty()) {
                val picker = Spinner(this)
                picker.adapter = spinnerAdapter(students.map { "${it.optString("full_name")} · ${it.optString("email")}" })
                root.addView(picker)
                root.addView(button(if (swahili) "Ongeza mwanachuo" else "Add student") {
                    val studentId = students.getOrNull(picker.selectedItemPosition)?.optInt("id") ?: 0
                    if (studentId > 0) {
                        runApi({ api!!.addPlatformGroupMember(groupId, studentId) }) {
                            loadAdminGroupMembers(groupId)
                        }
                    }
                })
            } else root.addView(label(if (swahili) "Hakuna mwanachuo mwingine wa kuongeza." else "No other students available to add.", 14))
            root.addView(label(if (swahili) "Wanachama waliopo" else "Current members", 18, true))
            if (members == null || members.length() == 0) root.addView(label(if (swahili) "Hakuna wanachama." else "No members.", 14))
            else for (index in 0 until members.length()) {
                val member = members.optJSONObject(index) ?: continue
                val memberId = member.optInt("id")
                val card = LinearLayout(this).apply {
                    orientation = LinearLayout.VERTICAL
                    setPadding(14, 10, 14, 10)
                    background = roundedBackground(
                        AppTheme.surfaceColor,
                        AppTheme.lineColor,
                        16f
                    )
                }
                card.addView(label(member.optString("full_name"), 15, true))
                card.addView(label(member.optString("email"), 13))
                card.addView(button(if (swahili) "Ondoa mwanachuo" else "Remove student") {
                    runApi({ api!!.removePlatformGroupMember(groupId, memberId) }) { loadAdminGroupMembers(groupId) }
                })
                root.addView(card, cardLayoutParams())
            }
            setContentView(wrap(root))
            busy(false)
        }
    }
    private fun loadNotifications() {
        busy(true)
        runApi({ api!!.loadNotifications() }) { notifications ->
            root = page(); addBrand(root)
            root.addView(label(if (swahili) "Arifa zako" else "Your notifications", 23, true))
            root.addView(button(if (swahili) "Rudi mwanzo" else "Back to dashboard") { showDashboard() })
            if (notifications.isEmpty()) {
                root.addView(label(if (swahili) "Huna arifa mpya." else "No notifications yet.", 15))
            } else notifications.forEach { notification ->
                val notificationId = notification.optInt("id")
                val title = notification.optString("title")
                val message = notification.optString("message")
                val isRead = !notification.isNull("read_at") && notification.optString("read_at").isNotBlank()
                val card = LinearLayout(this).apply {
                    orientation = LinearLayout.VERTICAL
                    setPadding(16, 12, 16, 12)
                    background = roundedBackground(
                        if (isRead) AppTheme.surfaceColor else AppTheme.brandSoftColor,
                        AppTheme.lineColor,
                        16f
                    )
                }
                card.addView(label(title, 16, true))
                card.addView(label(message, 14))
                if (!isRead) card.addView(button(if (swahili) "Weka kuwa imesomwa" else "Mark as read") {
                    busy(true)
                    runApi({ api!!.markNotificationRead(notificationId) }) { loadNotifications() }
                })
                root.addView(card, cardLayoutParams())
            }
            setContentView(wrap(root))
        }
    }

    private fun loadClaims() {
        busy(true)
        runApi({ api!!.loadClaims() }) { claims ->
            root = page(); addBrand(root)
            root.addView(label(if (swahili) "Madai yangu" else "My claims", 23, true))
            root.addView(button(if (swahili) "Rudi mwanzo" else "Back to dashboard") { showDashboard() })
            if (claims.isEmpty()) {
                root.addView(label(if (swahili) "Bado hujawasilisha claim." else "You have not submitted any claims.", 15))
            } else claims.forEach { claim ->
                val title = claim.optString("lost_item_name", "Claim #${claim.optInt("id")}")
                val found = claim.optString("found_item_name")
                val statusText = claim.optString("status").replace('_', ' ')
                val card = LinearLayout(this).apply {
                    orientation = LinearLayout.VERTICAL
                    setPadding(16, 12, 16, 12)
                    background = roundedBackground(AppTheme.surfaceColor, AppTheme.lineColor, 16f)
                }
                card.addView(label(title, 16, true))
                card.addView(label(if (swahili) "Kitu kilichopatikana: $found" else "Found item: $found", 14))
                card.addView(label(if (swahili) "Hali: $statusText" else "Status: $statusText", 13))
                claim.optString("decision_reason").takeIf { it.isNotBlank() }?.let { card.addView(label(it, 13)) }
                root.addView(card, cardLayoutParams())
            }
            setContentView(wrap(root))
        }
    }

    private fun loadAdminClaims() {
        busy(true)
        runApi({ api!!.loadAdminClaims() }) { claims ->
            root = page(); addBrand(root)
            root.addView(label(if (swahili) "Uhakiki wa madai" else "Claim review", 23, true))
            root.addView(button(if (swahili) "Rudi mwanzo" else "Back to dashboard") { showDashboard() })
            if (claims.isEmpty()) {
                root.addView(label(if (swahili) "Hakuna madai yanayosubiri." else "No claims to review.", 15))
            } else claims.forEach { claim ->
                val claimId = claim.optInt("id")
                val statusText = claim.optString("status").replace('_', ' ')
                val card = LinearLayout(this).apply {
                    orientation = LinearLayout.VERTICAL
                    setPadding(16, 12, 16, 12)
                    background = roundedBackground(AppTheme.surfaceColor, AppTheme.lineColor, 16f)
                }
                card.addView(label("Claim #$claimId · $statusText", 16, true))
                card.addView(label(
                    (if (swahili) "Mwanachuo: " else "Student: ") + claim.optString("claimant_name"), 14
                ))
                card.addView(label(
                    (if (swahili) "Kitu kilichopotea: " else "Lost item: ") + claim.optString("lost_item_name"), 14
                ))
                card.addView(label(
                    (if (swahili) "Kitu kilichopatikana: " else "Found item: ") + claim.optString("found_item_name"), 14
                ))
                card.addView(button(if (swahili) "Fungua uhakiki" else "Review claim") {
                    loadAdminClaimDetail(claimId)
                })
                root.addView(card, cardLayoutParams())
            }
            setContentView(wrap(root))
        }
    }

    private fun loadAdminClaimDetail(claimId: Int) {
        busy(true)
        runApi({ api!!.loadAdminClaim(claimId) }) { claim ->
            showAdminClaimDetail(claim)
        }
    }

    private fun showAdminClaimDetail(claim: JSONObject) {
        val claimId = claim.optInt("id")
        val claimStatus = claim.optString("status")
        root = page(); addBrand(root)
        root.addView(label(if (swahili) "Uhakiki wa Claim #$claimId" else "Claim #$claimId review", 23, true))
        root.addView(button(if (swahili) "Rudi kwenye madai" else "Back to claims") { loadAdminClaims() })
        fun detail(caption: String, key: String) {
            val value = claim.optString(key).takeIf { it.isNotBlank() && it != "null" } ?: "—"
            root.addView(label("$caption: $value", 14))
        }
        detail(if (swahili) "Mwanachuo" else "Claimant", "claimant_name")
        detail(if (swahili) "Barua pepe" else "Email", "claimant_email")
        detail(if (swahili) "Simu" else "Phone", "claimant_phone")
        detail(if (swahili) "Ujumbe wa claim" else "Claim message", "message")
        detail(if (swahili) "Hali" else "Status", "status")
        detail(if (swahili) "Alama ya match" else "Match score", "match_score")
        root.addView(label(if (swahili) "Taarifa ya kilichopotea" else "Lost-item report", 18, true))
        detail(if (swahili) "Jina" else "Item", "lost_item_name")
        detail(if (swahili) "Maelezo" else "Description", "lost_description")
        detail(if (swahili) "Rangi" else "Colour", "lost_colour")
        detail("Brand / Model", "lost_brand_model")
        detail(if (swahili) "Sifa za kipekee" else "Distinctive features", "lost_distinctive_features")
        detail(if (swahili) "Tarehe" else "Date", "lost_incident_date")
        detail(if (swahili) "Eneo" else "Location", "lost_location")
        root.addView(label(if (swahili) "Siri ya umiliki (Admin pekee)" else "Private ownership clue (Admin only)", 17, true))
        root.addView(label(claim.optString("ownership_clue").ifBlank { "—" }, 15))
        root.addView(label(if (swahili) "Taarifa ya kilichopatikana" else "Found-item report", 18, true))
        detail(if (swahili) "Jina" else "Item", "found_item_name")
        detail(if (swahili) "Maelezo" else "Description", "found_description")
        detail(if (swahili) "Rangi" else "Colour", "found_colour")
        detail("Brand / Model", "found_brand_model")
        detail(if (swahili) "Sifa za kipekee" else "Distinctive features", "found_distinctive_features")
        detail(if (swahili) "Tarehe" else "Date", "found_incident_date")
        detail(if (swahili) "Eneo" else "Location", "found_location")
        detail(if (swahili) "Mahali ilipohifadhiwa" else "Custody location", "custody_location")
        status = label("", 13); root.addView(status)

        if (claimStatus == "pending" || claimStatus == "more_information_required") {
            val reason = multilineField(if (swahili) "Sababu / maelekezo kwa mwanafunzi" else "Decision reason / instructions")
            root.addView(reason)
            root.addView(button(if (swahili) "Omba taarifa zaidi" else "Request more information") {
                submitAdminClaimDecision(claimId, "more_information_required", reason.text.toString())
            })
            root.addView(button(if (swahili) "Kataa claim" else "Reject claim") {
                submitAdminClaimDecision(claimId, "rejected", reason.text.toString())
            })
            root.addView(button(if (swahili) "Idhinisha claim" else "Approve claim") {
                submitAdminClaimDecision(claimId, "approved", reason.text.toString())
            })
        } else if (claimStatus == "approved") {
            val notes = multilineField(if (swahili) "Maelezo ya makabidhiano (hiari)" else "Handover notes (optional)")
            root.addView(notes)
            root.addView(button(if (swahili) "Thibitisha makabidhiano" else "Record handover") {
                AlertDialog.Builder(this)
                    .setTitle(if (swahili) "Thibitisha makabidhiano?" else "Confirm handover?")
                    .setMessage(
                        if (swahili) {
                            "Endelea tu baada ya kumpa mmiliki halisi kitu. Hatua hii itafunga kesi."
                        } else {
                            "Continue only after the item has physically been returned to its rightful owner. This action closes the case."
                        }
                    )
                    .setNegativeButton(if (swahili) "Ghairi" else "Cancel", null)
                    .setPositiveButton(if (swahili) "Thibitisha" else "Confirm") { _, _ ->
                        busy(true)
                        runApi({ api!!.recordHandover(claimId, notes.text.toString()) }) {
                            status.text = if (swahili) "Makabidhiano yamehifadhiwa; kesi imefungwa." else "Handover recorded; case closed."
                            loadAdminClaims()
                        }
                    }
                    .show()
            })
        } else {
            root.addView(label(if (swahili) "Claim hii tayari imefanyiwa uamuzi wa mwisho." else "This claim has already been finalized.", 14))
        }
        setContentView(wrap(root))
        busy(false)
    }

    private fun submitAdminClaimDecision(claimId: Int, decision: String, reason: String) {
        if (decision != "approved" && reason.isBlank()) {
            status.text = if (swahili) "Andika sababu ya uamuzi huu." else "Enter a reason for this decision."
            return
        }
        busy(true)
        runApi({ api!!.decideAdminClaim(claimId, decision, reason) }) {
            loadAdminClaimDetail(claimId)
        }
    }

    private fun showReportForm() {
        busy(true)
        runApi({ api!!.loadCategories() }) { categories ->
            if (categories.isEmpty()) {
                status.text = if (swahili) "Aina za vitu hazijapatikana." else "No item categories are available."
                return@runApi
            }
            root = page()
            addBrand(root)
            root.addView(label(if (swahili) "Wasilisha ripoti mpya" else "Create a report", 23, true))

            val reportType = Spinner(this)
            val typeLabels = listOf(
                if (swahili) "Nimepoteza kitu" else "I lost an item",
                if (swahili) "Nimepata kitu" else "I found an item"
            )
            reportType.adapter = spinnerAdapter(typeLabels)
            val category = Spinner(this)
            category.adapter = spinnerAdapter(categories.map { it.optString("name") })

            val itemName = field(if (swahili) "Jina la kitu" else "Item name")
            val description = multilineField(if (swahili) "Maelezo ya kitu" else "Item description")
            val incidentDate = field(if (swahili) "Tarehe (YYYY-MM-DD)" else "Date (YYYY-MM-DD)")
            val location = field(if (swahili) "Mahali kilipopotea/kupatikana" else "Incident location")
            val colour = field(if (swahili) "Rangi (hiari)" else "Colour (optional)")
            val brand = field(if (swahili) "Brand/model (hiari)" else "Brand/model (optional)")
            val clue = multilineField(
                if (swahili) "Siri ya umiliki (kwa ripoti ya kilichopotea)"
                else "Private ownership clue (lost items)"
            )
            val custody = field(
                if (swahili) "Mahali kitu kilipohifadhiwa (kwa kilichopatikana)"
                else "Custody location (found items)"
            )

            listOf(
                reportType, category, itemName, description, incidentDate,
                location, colour, brand, clue, custody
            ).forEach { root.addView(it) }

            selectedAttachmentUri = null
            val attachmentStatus = label(
                if (swahili) "Picha ya ushahidi (hiari, JPG/PNG/WEBP, hadi MB 5)" else "Evidence image (optional, JPG/PNG/WEBP, up to 5 MB)",
                13
            )
            root.addView(button(if (swahili) "Piga picha kwa kamera" else "Take a photo") {
                launchCameraCapture()
            })
            root.addView(button(if (swahili) "Chagua picha kutoka simu" else "Choose image from phone") {
                val intent = Intent(Intent.ACTION_OPEN_DOCUMENT).apply {
                    addCategory(Intent.CATEGORY_OPENABLE)
                    type = "image/*"
                }
                startActivityForResult(intent, attachmentPickerRequest)
            })
            attachmentPreview = ImageView(this).apply {
                adjustViewBounds = true
                scaleType = ImageView.ScaleType.FIT_CENTER
                visibility = View.GONE
                contentDescription = if (swahili) "Mwonekano wa picha ya ushahidi" else "Evidence image preview"
            }
            root.addView(attachmentPreview, LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT,
                (180 * resources.displayMetrics.density).toInt()
            ))
            root.addView(button(if (swahili) "Ondoa picha" else "Remove image") {
                selectedAttachmentUri = null
                attachmentPreview.setImageDrawable(null)
                attachmentPreview.visibility = View.GONE
                status.text = if (swahili) "Picha imeondolewa." else "Image removed."
            })
            root.addView(attachmentStatus)
            status = label("", 13)
            root.addView(status)
            root.addView(button(if (swahili) "Tuma ripoti" else "Submit report") {
                val isLost = reportType.selectedItemPosition == 0
                if (itemName.text.length < 2 || description.text.length < 5 ||
                    incidentDate.text.isBlank() || location.text.length < 2 ||
                    (isLost && clue.text.isBlank()) || (!isLost && custody.text.isBlank())) {
                    status.text = if (swahili) "Jaza taarifa zote zinazohitajika." else "Complete all required fields."
                    return@button
                }
                val body = JSONObject()
                    .put("report_type", if (isLost) "lost" else "found")
                    .put("category_id", categories[category.selectedItemPosition].optInt("id"))
                    .put("item_name", itemName.text.toString().trim())
                    .put("description", description.text.toString().trim())
                    .put("incident_date", incidentDate.text.toString().trim())
                    .put("location", location.text.toString().trim())
                    .put("colour", colour.text.toString().trim())
                    .put("brand_model", brand.text.toString().trim())
                    .put("ownership_clue", if (isLost) clue.text.toString().trim() else "")
                    .put("custody_location", if (!isLost) custody.text.toString().trim() else "")
                busy(true)
                val imageUri = selectedAttachmentUri
                runApi({
                    val created = api!!.createReport(body)
                    var attachmentError: String? = null
                    if (imageUri != null) {
                        try {
                            val reportId = created.optInt("id")
                            check(reportId > 0) { "Server haikurudisha namba ya ripoti." }
                            val mime = contentResolver.getType(imageUri) ?: "image/jpeg"
                            val bytes = contentResolver.openInputStream(imageUri)?.use { input ->
                                val output = java.io.ByteArrayOutputStream()
                                val buffer = ByteArray(8192)
                                var total = 0

                                while (true) {
                                    val count = input.read(buffer)
                                    if (count < 0) break
                                    total += count
                                    require(total <= 5 * 1024 * 1024) { "Picha imezidi MB 5." }
                                    output.write(buffer, 0, count)
                                }

                                output.toByteArray()
                            } ?: throw IllegalStateException("Imeshindikana kusoma picha iliyochaguliwa.")

                            api!!.uploadReportAttachment(reportId, bytes, mime, "report-image")
                        } catch (error: Exception) {
                            attachmentError = error.message ?: "Picha haikupakiwa."
                        }
                    }
                    JSONObject().put("report", created).put("attachment_error", attachmentError ?: JSONObject.NULL)
                }) { result ->
                    val created = result.optJSONObject("report") ?: JSONObject()
                    val reference = created.optString("reference_code")
                    val uploadError = result.optString("attachment_error").takeIf { it.isNotBlank() && it != "null" }
                    status.text = if (uploadError == null) {
                        if (imageUri != null) {
                            if (swahili) "Ripoti na picha vimepokelewa. Namba: $reference" else "Report and image submitted. Reference: $reference"
                        } else {
                            if (swahili) "Ripoti imepokelewa. Namba: $reference" else "Report submitted. Reference: $reference"
                        }
                    } else {
                        if (swahili) "Ripoti imepokelewa ($reference), lakini picha haikupakiwa: $uploadError" else "Report $reference was submitted, but the image failed to upload: $uploadError"
                    }
                    selectedAttachmentUri = null
                    root.addView(button(if (swahili) "Rudi kwenye ripoti" else "Back to reports") { loadReports("student") })
                }
            })
            root.addView(button(if (swahili) "Ghairi" else "Cancel") { showDashboard() })
            setContentView(wrap(root))
            busy(false)
        }
    }

    private fun spinnerAdapter(values: List<String>) = ArrayAdapter(
        this, android.R.layout.simple_spinner_item, values
    ).also { it.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item) }

    private fun multilineField(hintText: String) = EditText(this).apply {
        hint = hintText
        textSize = 16f
        minLines = 3
        maxLines = 5
        gravity = android.view.Gravity.TOP
        inputType = 1 or 0x00020000
        setTextColor(AppTheme.inkColor)
        setHintTextColor(AppTheme.mutedColor)
        background = roundedBackground(AppTheme.surfaceColor, AppTheme.lineColor, 10f)
        setPadding(dp(14), dp(12), dp(14), dp(12))
    }

    private fun <T : Any> runApi(task: () -> T, success: (T) -> Unit) {
        executor.execute {
            try {
                val result = task()
                runOnUiThread { success(result) }
            } catch (error: Exception) {
                runOnUiThread {
                    busy(false)
                    status.text = error.message ?: if (swahili) "Hitilafu imetokea." else "Something went wrong."
                }
            }
        }
    }

    private fun launchCameraCapture() {
        if (Build.VERSION.SDK_INT <= Build.VERSION_CODES.P &&
            checkSelfPermission(Manifest.permission.WRITE_EXTERNAL_STORAGE) != PackageManager.PERMISSION_GRANTED
        ) {
            requestPermissions(
                arrayOf(Manifest.permission.WRITE_EXTERNAL_STORAGE),
                cameraPermissionRequest
            )
            return
        }

        val fileDetails = ContentValues().apply {
            put(MediaStore.Images.Media.DISPLAY_NAME, "rucu-evidence-${System.currentTimeMillis()}.jpg")
            put(MediaStore.Images.Media.MIME_TYPE, "image/jpeg")
        }
        val outputUri = contentResolver.insert(
            MediaStore.Images.Media.EXTERNAL_CONTENT_URI,
            fileDetails
        )

        if (outputUri == null) {
            status.text = if (swahili) {
                "Imeshindikana kuandaa sehemu ya kuhifadhi picha."
            } else {
                "Could not prepare a location for the camera photo."
            }
            return
        }

        val cameraIntent = Intent(MediaStore.ACTION_IMAGE_CAPTURE).apply {
            putExtra(MediaStore.EXTRA_OUTPUT, outputUri)
            addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION or Intent.FLAG_GRANT_WRITE_URI_PERMISSION)
        }

        if (cameraIntent.resolveActivity(packageManager) == null) {
            contentResolver.delete(outputUri, null, null)
            status.text = if (swahili) {
                "Hakuna programu ya kamera iliyopatikana."
            } else {
                "No camera app is available."
            }
            return
        }

        pendingCameraUri = outputUri
        try {
            startActivityForResult(cameraIntent, cameraRequest)
        } catch (error: Exception) {
            pendingCameraUri = null
            contentResolver.delete(outputUri, null, null)
            status.text = error.message ?: if (swahili) {
                "Kamera haikuweza kufunguliwa."
            } else {
                "The camera could not be opened."
            }
        }
    }

    private fun showAttachmentPreview() {
        val uri = selectedAttachmentUri ?: return

        try {
            val bounds = BitmapFactory.Options().apply {
                inJustDecodeBounds = true
            }
            contentResolver.openInputStream(uri)?.use { stream ->
                BitmapFactory.decodeStream(stream, null, bounds)
            }

            val previewOptions = BitmapFactory.Options().apply {
                inSampleSize = ImagePreview.calculateSampleSize(
                    bounds.outWidth,
                    bounds.outHeight
                )
            }
            val preview = contentResolver.openInputStream(uri)?.use { stream ->
                BitmapFactory.decodeStream(stream, null, previewOptions)
            }

            attachmentPreview.setImageBitmap(preview)
            attachmentPreview.visibility = if (preview != null) View.VISIBLE else View.GONE
        } catch (_: Exception) {
            attachmentPreview.setImageDrawable(null)
            attachmentPreview.visibility = View.GONE
            status.text = if (swahili) {
                "Picha imechaguliwa lakini preview haikuweza kuonyeshwa."
            } else {
                "The image was selected, but its preview could not be displayed."
            }
        }
    }

    private fun busy(value: Boolean) {
        status.visibility = if (value) View.VISIBLE else View.GONE
        if (value) status.text = if (swahili) "Tafadhali subiri..." else "Please wait..."
    }

    private fun page() = LinearLayout(this).apply {
        orientation = LinearLayout.VERTICAL
        setPadding(dp(20), dp(24), dp(20), dp(24))
        setBackgroundColor(AppTheme.canvasColor)
    }

    private fun wrap(content: View) = ScrollView(this).apply {
        isFillViewport = true
        addView(content)
    }

    private fun addBrand(parent: LinearLayout) {
        parent.addView(label("RUCU  •  LOST & FOUND", 13, true).apply {
            setTextColor(AppTheme.brandColor)
            setPadding(0, 0, 0, dp(20))
        })
    }

    private fun label(value: String, size: Int, bold: Boolean = false) = TextView(this).apply {
        text = value
        textSize = size.toFloat()
        setTextColor(AppTheme.inkColor)
        if (bold) setTypeface(typeface, Typeface.BOLD)
        setPadding(0, dp(6), 0, dp(6))
    }

    private fun field(hintText: String) = EditText(this).apply {
        hint = hintText
        textSize = 16f
        setSingleLine(true)
        setTextColor(AppTheme.inkColor)
        setHintTextColor(AppTheme.mutedColor)
        background = roundedBackground(AppTheme.surfaceColor, AppTheme.lineColor, 10f)
        setPadding(dp(14), dp(12), dp(14), dp(12))
    }

    private fun button(title: String, action: () -> Unit) = Button(this).apply {
        text = title
        isAllCaps = false
        setTextColor(0xFFFFFFFF.toInt())
        textSize = 14f
        minHeight = dp(48)
        elevation = dp(1).toFloat()
        background = roundedBackground(AppTheme.brandColor, AppTheme.brandDarkColor, 12f)
        setPadding(dp(18), dp(10), dp(18), dp(10))
        layoutParams = LinearLayout.LayoutParams(
            LinearLayout.LayoutParams.MATCH_PARENT,
            LinearLayout.LayoutParams.WRAP_CONTENT
        ).apply {
            bottomMargin = dp(10)
        }
        setOnClickListener { action() }
    }

    private fun cardLayoutParams() = LinearLayout.LayoutParams(
        LinearLayout.LayoutParams.MATCH_PARENT,
        LinearLayout.LayoutParams.WRAP_CONTENT
    ).apply {
        bottomMargin = dp(12)
    }

    private fun applyWindowTheme() {
        window.statusBarColor = AppTheme.brandDarkColor
        window.navigationBarColor = AppTheme.canvasColor
        window.decorView.systemUiVisibility = View.SYSTEM_UI_FLAG_LIGHT_NAVIGATION_BAR
    }

    private fun roundedBackground(
        fillColor: Int,
        strokeColor: Int,
        cornerRadiusDp: Float
    ) = GradientDrawable().apply {
        shape = GradientDrawable.RECTANGLE
        setColor(fillColor)
        setStroke(dp(1), strokeColor)
        cornerRadius = dp(cornerRadiusDp.toInt()).toFloat()
    }

    private fun dp(value: Int): Int =
        (value * resources.displayMetrics.density).toInt()

}

/**
 * Calculates a power-of-two sample size for memory-friendly image previews.
 *
 * Kept alongside the Activity to ensure the Android module compiles the helper
 * with the screen that uses it.
 */
private object ImagePreview {
    private const val TARGET_WIDTH = 1_200
    private const val TARGET_HEIGHT = 900

    fun calculateSampleSize(width: Int, height: Int): Int {
        if (width <= 0 || height <= 0) return 1

        var sampleSize = 1

        while (width / (sampleSize * 2) >= TARGET_WIDTH ||
            height / (sampleSize * 2) >= TARGET_HEIGHT
        ) {
            sampleSize *= 2
        }

        return sampleSize
    }
}
