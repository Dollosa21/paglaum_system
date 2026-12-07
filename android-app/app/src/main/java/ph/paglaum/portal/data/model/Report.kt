package ph.paglaum.portal.data.model

data class Report(
    val reportId: String = "",
    val reportTitle: String = "",
    val generatedBy: String = "",
    val totalApplicants: Int = 0,
    val approvedCount: Int = 0,
    val totalDisbursed: Double = 0.0,
    val reportDate: Long = System.currentTimeMillis()
)
