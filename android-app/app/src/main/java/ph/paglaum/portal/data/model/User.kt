package ph.paglaum.portal.data.model

data class User(
    val userId: String = "",
    val email: String = "",
    val fullName: String = "",
    val role: String = "applicant", // applicant, admin, staff
    val createdAt: Long = System.currentTimeMillis()
)
