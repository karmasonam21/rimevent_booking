# Prefix Schema ER Diagram

```mermaid
erDiagram
    tblUser ||--o{ tblBooking : "pkUser -> fkUser"
    tblHall ||--o{ tblBooking : "pkHall -> fkHall"
    tblBooking ||--o| tblPayment : "pkBooking -> fkBooking"
    tblBooking ||--o| tblReport : "pkBooking -> fkBooking"
    tblBooking ||--o{ tblNotification : "pkBooking -> fkRelatedBooking"
    tblBooking ||--o{ tblPaymentRefund : "pkBooking -> fkBooking"
    tblPayment ||--o{ tblPaymentTransaction : "pkPayment -> fkPayment"
    tblBooking ||--o{ tblPaymentTransaction : "pkBooking -> fkBooking"
    tblBooking ||--o| tblFinalVoucher : "pkBooking -> fkBooking"
    tblUser ||--o{ tblCommunityEvent : "pkUser -> fkUser"
    tblCommunityEvent ||--o{ tblEventImage : "pkCommunityEvent -> fkCommunityEvent"
    tblCommunityEvent ||--o{ tblEventLike : "pkCommunityEvent -> fkCommunityEvent"
    tblCommunityEvent ||--o{ tblEventComment : "pkCommunityEvent -> fkCommunityEvent"
    tblCommunityEvent ||--o{ tblSavedEvent : "pkCommunityEvent -> fkCommunityEvent"
    tblCommunityEvent ||--o{ tblEventReport : "pkCommunityEvent -> fkCommunityEvent"

    tblUser {
        BIGINT pkUser PK
        string fldUserName
        string fldEmail
        string fldPhone
        string fldRole
        string fldAccountStatus
        datetime fldCreatedDate
    }

    tblHall {
        int pkHall PK
        string fldHallName
        string fldHallType
        int fldCapacity
        decimal fldPrice
        string fldAvailabilityStatus
        datetime fldCreatedDate
    }

    tblBooking {
        int pkBooking PK
        int fkUser FK
        int fkHall FK
        string fldEventName
        date fldEventDate
        string fldEventTime
        decimal fldTotalAmount
        string fldBookingStatus
        datetime fldCreatedDate
    }

    tblPayment {
        int pkPayment PK
        int fkBooking FK
        int fkUser FK
        decimal fldPaymentAmount
        string fldPaymentMethod
        string fldPaymentStatus
        datetime fldCreatedDate
    }

    tblReport {
        int pkReport PK
        int fkUser FK
        int fkBooking FK
        string fldHallName
        date fldBookingDate
        string fldBookingStatus
        string fldPaymentStatus
    }
```
