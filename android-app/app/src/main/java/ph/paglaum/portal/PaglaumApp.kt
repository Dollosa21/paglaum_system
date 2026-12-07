package ph.paglaum.portal

import android.app.Application
import android.util.Log
import android.widget.Toast
import com.google.firebase.auth.FirebaseAuth
import com.google.firebase.auth.FirebaseAuthException
import com.google.firebase.firestore.FirebaseFirestore
import com.google.firebase.firestore.FirebaseFirestoreException
import com.google.firebase.firestore.SetOptions
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.launch
import kotlinx.coroutines.tasks.await
import kotlinx.coroutines.withContext
import ph.paglaum.portal.data.model.Application as AppModel
import ph.paglaum.portal.data.model.Report
import ph.paglaum.portal.data.model.TransactionRecord
import ph.paglaum.portal.data.model.User

class PaglaumApp : Application() {
    private val seedScope = CoroutineScope(SupervisorJob() + Dispatchers.IO)

    override fun onCreate() {
        super.onCreate()
        seedScope.launch {
            seedFirestore()
        }
    }

    private suspend fun seedFirestore() {
        val auth = FirebaseAuth.getInstance()
        val user = auth.currentUser ?: try {
            auth.signInAnonymously().await().user
        } catch (error: FirebaseAuthException) {
            Log.e(TAG, "Firebase sign-in failed. Enable the Anonymous provider in Firebase Authentication.", error)
            showStatus("Firebase sign-in failed. Check Logcat.")
            return
        }

        if (user == null) {
            Log.e(TAG, "Firebase sign-in completed without a user.")
            showStatus("Firebase sign-in failed. Check Logcat.")
            return
        }

        val now = System.currentTimeMillis()
        val database = FirebaseFirestore.getInstance()
        val applicantId = user.uid
        val records = listOf(
            SeedRecord(
                path = "users/$applicantId",
                value = User(
                    userId = applicantId,
                    email = user.email.orEmpty(),
                    fullName = user.displayName ?: "Paglaum Test Applicant",
                    role = "applicant",
                    createdAt = now,
                ),
            ),
            SeedRecord(
                path = "applications/sample_$applicantId",
                value = AppModel(
                    applicationId = "sample_$applicantId",
                    applicantId = applicantId,
                    applicantName = user.displayName ?: "Paglaum Test Applicant",
                    scholarshipProgram = "Paglaum Tertiary Education Assistance",
                    status = "Pending",
                    gpa = 1.75,
                    submittedAt = now,
                    updatedAt = now,
                ),
            ),
            SeedRecord(
                path = "transactions/sample_$applicantId",
                value = TransactionRecord(
                    transactionId = "sample_$applicantId",
                    applicantId = applicantId,
                    amount = 5000.0,
                    type = "Sample Assistance Record",
                    status = "Pending",
                    timestamp = now,
                ),
            ),
            SeedRecord(
                path = "reports/sample_$applicantId",
                value = Report(
                    reportId = "sample_$applicantId",
                    reportTitle = "Paglaum Sample Application Report",
                    generatedBy = applicantId,
                    totalApplicants = 1,
                    approvedCount = 0,
                    totalDisbursed = 0.0,
                    reportDate = now,
                ),
            ),
        )

        var savedCount = 0
        val failedPaths = mutableListOf<String>()
        records.forEach { record ->
            try {
                val (collection, documentId) = record.path.split("/", limit = 2)
                database.collection(collection)
                    .document(documentId)
                    .set(record.value, SetOptions.merge())
                    .await()
                savedCount++
                Log.i(TAG, "Firestore write succeeded: ${record.path}")
            } catch (error: FirebaseFirestoreException) {
                failedPaths += record.path
                Log.e(
                    TAG,
                    "Firestore write failed: ${record.path}; code=${error.code}. Check Firestore rules and authentication.",
                    error,
                )
            }
        }

        if (failedPaths.isEmpty()) {
            Log.i(TAG, "Firestore seeding complete: $savedCount records saved.")
            showStatus("Firestore connected: $savedCount sample records saved.")
        } else {
            Log.e(TAG, "Firestore seeding incomplete: saved=$savedCount, failed=${failedPaths.joinToString()}")
            showStatus("Firestore: $savedCount saved, ${failedPaths.size} failed. Check Logcat.")
        }
    }

    private suspend fun showStatus(message: String) {
        withContext(Dispatchers.Main) {
            Toast.makeText(this@PaglaumApp, message, Toast.LENGTH_LONG).show()
        }
    }

    private data class SeedRecord(
        val path: String,
        val value: Any,
    )

    private companion object {
        const val TAG = "PaglaumFirestore"
    }
}
