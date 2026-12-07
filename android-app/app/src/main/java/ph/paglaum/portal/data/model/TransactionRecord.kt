package ph.paglaum.portal.data.model

data class TransactionRecord(
    val transactionId: String = "",
    val applicantId: String = "",
    val amount: Double = 0.0,
    val type: String = "Stipend Payout", // Stipend Payout, Book Allowance, Tuition Aid
    val status: String = "Completed", // Completed, Pending, Failed
    val timestamp: Long = System.currentTimeMillis()
)
