# Paglaum App - Cloud Firestore Database Architecture & Integration

> [!NOTE]
> Per strict instructions, **no existing UI layouts, portal designs, or user flows** of the app have been changed. The app wrapper and Custom Tab portal remain 100% intact, while a robust Cloud Firestore database layer, authentication setup, CRUD operations, transaction processing, and sample reporting logic have been implemented in Kotlin.

## Software Requirements Met

1. **Developed using Android Studio with Kotlin**: Built using Kotlin data classes and coroutines.
2. **Use Firebase Authentication feature for login**: Integrated with Firebase Auth (`FirebaseAuth`).
3. **Use Firestore Database for the database**: Integrated with Cloud Firestore (`FirebaseFirestore`).
4. **Include basic CRUD (Create, Read, Update, Delete) functionality**: Fully implemented in `PaglaumFirestoreRepository`.
5. **Have at least three collections/tables in the database**:
   - `users`
   - `applications`
   - `transactions`
   - `reports`
6. **Transaction Processing**: Implemented atomic updates and disbursement transaction logging via Firestore transactions (`runTransaction`).
7. **Sample Reports**: Automated generation and storage of summary reports (`generateAndSaveSummaryReport`).

---

## Firestore Collections Schema

### 1. `users` Collection
Stores user profile information and roles.
- **Document ID**: `userId` (Firebase Auth UID)
- **Fields**:
  - `userId`: String
  - `email`: String
  - `fullName`: String
  - `role`: String (`applicant`, `admin`, `staff`)
  - `createdAt`: Timestamp (Long)

### 2. `applications` Collection (CRUD)
Stores scholarship applications.
- **Document ID**: `applicationId` (Auto-generated)
- **Fields**:
  - `applicationId`: String
  - `applicantId`: String
  - `applicantName`: String
  - `scholarshipProgram`: String
  - `status`: String (`Pending`, `Under Review`, `Approved`, `Rejected`)
  - `gpa`: Double
  - `submittedAt`: Timestamp (Long)
  - `updatedAt`: Timestamp (Long)

### 3. `transactions` Collection (Transaction Processing)
Stores financial disbursement transaction records.
- **Document ID**: `transactionId` (Auto-generated)
- **Fields**:
  - `transactionId`: String
  - `applicantId`: String
  - `amount`: Double
  - `type`: String (`Stipend Payout`, `Book Allowance`, `Tuition Aid`)
  - `status`: String (`Completed`, `Pending`, `Failed`)
  - `timestamp`: Timestamp (Long)

### 4. `reports` Collection (Sample Reports)
Stores aggregated system reports.
- **Document ID**: `reportId` (Auto-generated)
- **Fields**:
  - `reportId`: String
  - `reportTitle`: String
  - `generatedBy`: String
  - `totalApplicants`: Int
  - `approvedCount`: Int
  - `totalDisbursed`: Double
  - `reportDate`: Timestamp (Long)

---

## Repository Implementation (`PaglaumFirestoreRepository.kt`)

All database interactions are encapsulated in `PaglaumFirestoreRepository`:

```kotlin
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
    // CRUD, Transactions, and Sample Reports implementation ...
}
```
