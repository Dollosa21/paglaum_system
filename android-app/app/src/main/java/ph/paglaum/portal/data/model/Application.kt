package ph.paglaum.portal.data.model

data class Application(
    val applicationId: String = "",
    val applicantId: String = "",
    val applicantName: String = "",
    val scholarshipProgram: String = "",
    val status: String = "Pending", // Pending, Under Review, Approved, Rejected
    val gpa: Double = 0.0,
    val submittedAt: Long = System.currentTimeMillis(),
    val updatedAt: Long = System.currentTimeMillis()
)
