# Case Study 05: Community Chat & Notice Board API

**Branch:** `feat/chat-api`  
**Status:** Completed & Verified  

---

## 1. Objectives & Implementation
In this phase, we built the real-time communication foundation for FlatCrew:
- **Chat Message Retrieval (`MessageController@index`):**
  - `GET /api/messages` — Retrieves paginated chat history (30 messages per page) ordered descending, optimizing query performance and reducing payload size.
  - Eager loads sender details (`user:id,name,room_no`) to eliminate N+1 query overhead.
- **Message Dispatch & Media Handling (`MessageController@store`):**
  - `POST /api/messages` — Handles text, emojis, image receipts, and voice notes (`mp3`, `wav`, `webm`).
  - Automatically detects file types and stores media securely in public disk storage (prepared for cloud storage migration like Cloudinary/AWS S3).

---

## 2. Technical Issue & Resolution Log

### Issue: Missing `body` Column in `messages` Table (`SQLSTATE[42S22]`)
- **Symptom:** Sending a chat message returned an HTTP `500 Internal Server Error` stating that column `body` was not found in the `messages` table.
- **Root Cause:** The initial schema migration lacked the required chat payload columns.
- **Resolution:** Created a dedicated schema migration (`add_columns_to_messages_table`) using Laravel Schema builder to conditionally inject `body`, `media_url`, and `media_type` columns.

---

## 3. Verification
Verified via authenticated Postman requests (`Bearer Token`):
- `POST /api/messages` successfully persisted text/emoji payloads with HTTP `201 Created`.
- `GET /api/messages` returned HTTP `200 OK` with paginated message history and sender details.