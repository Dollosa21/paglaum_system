package ph.paglaum.portal.data.repository

import com.google.firebase.auth.FirebaseAuth
import com.google.firebase.firestore.FirebaseFirestore
import ph.paglaum.portal.data.model.Application
import ph.paglaum.portal.data.model.Report
import ph.paglaum.portal.data.model.TransactionRecord
import ph.paglaum.portal.data.model.User
import kotlinx.coroutines.tasks.await

class PaglaumFirestoreRepository(
    private val auth: FirebaseAuth = FirebaseAuth.getInstance(),
    private val firestore: FirebaseFirestore = FirebaseFirestore.getInstance()
) {

    // --- USERS COLLECTION (Auth & Profile) ---
    suspend fun saveUser(user: User) {
        firestore.collection("users").document(user.userId).set(user).await()
    }

    suspend fun getUser(userId: String): User? {
        val snapshot = firestore.collection("users").document(userId).get().await()
        return snapshot.toObject(User::class.java)
    }

    // --- APPLICATIONS COLLECTION (CRUD Functionality) ---
    suspend fun createApplication(application: Application): String {
        val docRef = firestore.collection("applications").document()
        val appWithId = application.copy(applicationId = docRef.id)
        docRef.set(appWithId).await()
        return docRef.id
    }

    suspend fun getApplication(applicationId: String): Application? {
        val snapshot = firestore.collection("applications").document(applicationId).get().await()
        return snapshot.toObject(Application::class.java)
    }

    suspend fun updateApplication(applicationId: String, updates: Map<String, Any>): Unit {
        firestore.collection("applications").document(applicationId).update(updates).await()
    }

    suspend fun deleteApplication(applicationId: String): Unit {
        firestore.collection("applications").document(applicationId).delete().await()
    }

    suspend fun getAllApplications(): List<Application> {
        val snapshot = firestore.collection("applications").get().await()
        return snapshot.documents.mapNotNull { it.toObject(Application::class.java) }
    }

    // --- TRANSACTIONS COLLECTION & TRANSACTION PROCESSING ---
    suspend fun processApprovalAndDisbursement(applicationId: String, applicantId: String, amount: Double): Unit {
        firestore.runTransaction { transaction ->
            val appRef = firestore.collection("applications").document(applicationId)
            val txRef = firestore.collection("transactions").document()

            // Update application status to Approved
            transaction.update(appRef, mapOf("status" to "Approved", "updatedAt" to System.currentTimeMillis()))

            // Create transaction record
            val txRecord = TransactionRecord(
                transactionId = txRef.id,
                applicantId = applicantId,
                amount = amount,
                type = "Stipend Payout",
                status = "Completed",
                timestamp = System.currentTimeMillis()
            )
            transaction.set(txRef, txRecord)
        }.await()
    }

    // --- REPORTS COLLECTION (Sample Reports) ---
    suspend fun generateAndSaveSummaryReport(generatedBy: String): Report {
        val applications = getAllApplications()
        val totalApplicants = applications.size
        val approvedCount = applications.count { it.status == "Approved" }

        val txSnapshot = firestore.collection("transactions").get().await()
        val totalDisbursed = txSnapshot.documents
            .mapNotNull { it.toObject(TransactionRecord::class.java) }
            .sumOf { it.amount }

        val reportRef = firestore.collection("reports").document()
        val report = Report(
            reportId = reportRef.id,
            reportTitle = "Scholarship Disbursal & Applicant Summary Report",
            generatedBy = generatedBy,
            totalApplicants = totalApplicants,
            approvedCount = approvedCount,
            totalDisbursed = totalDisbursed,
            reportDate = System.currentTimeMillis()
        )

        reportRef.set(report).await()
        return report
    }
}
