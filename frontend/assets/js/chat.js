/* Community Chat, Voice Recorder, GIF, Pinning, Edit/Delete, Reactions & Read Receipts Module */
const ChatManager = {
  pollInterval: null,
  mediaRecorder: null,
  audioChunks: [],
  isRecording: false,
  eventsBound: false,
  isFetching: false,
  pendingFetch: null,
  hasLoadedOnce: false,
  editingMessageId: null,
  confirmDeleteId: null,
  openReactionPickerId: null,
  lastMessagesCache: [],
  lastPinnedCache: [],

  supportedEmojis: ["👍", "❤️", "😂", "🔥", "😮", "🙏"],

  presetGifs: [
    { label: "Approved ⚡", url: "https://media.giphy.com/media/111ebonMs90YLu/giphy.gif" },
    { label: "Bazar Done 🛒", url: "https://media.giphy.com/media/l0MYt5jPR6QX5pnqM/giphy.gif" },
    { label: "Hungry / Meal 🍽️", url: "https://media.giphy.com/media/3o7TKtnuHOHHUjR38Y/giphy.gif" },
    { label: "Money / Deposit 💰", url: "https://media.giphy.com/media/67ThRZlYBvibtdF9JH/giphy.gif" },
    { label: "Alert / Issue 🔥", url: "https://media.giphy.com/media/QMHoU66sBXqqLqYvGO/giphy.gif" },
    { label: "GG / Nice 🎯", url: "https://media.giphy.com/media/artj92V8o75VPL7AeQ/giphy.gif" }
  ],

  async init() {
    this.renderGifDrawer();
    this.bindEvents();
    this.startPolling();
    await this.fetchMessages();
  },

  isChatViewActive() {
    const chatSection = document.getElementById("view-chat");
    return Boolean(chatSection && chatSection.classList.contains("active"));
  },

  async onViewActivated() {
    await this.fetchMessages(true, true);
  },

  renderGifDrawer() {
    const drawer = document.getElementById("gifDrawer");
    if (!drawer) return;

    drawer.innerHTML = this.presetGifs.map(gif => `
      <div class="gif-item" data-url="${gif.url}" style="cursor:pointer; border:2px solid var(--sk-ink); box-shadow:2px 2px 0 var(--sk-ink); overflow:hidden; background:var(--sk-card); text-align:center;">
        <img src="${gif.url}" alt="${gif.label}" style="width:100%; height:70px; object-fit:cover; display:block;">
        <div style="font-size:10px; font-weight:700; padding:4px; color:var(--sk-ink); font-family:'Orbitron',sans-serif;">${gif.label}</div>
      </div>
    `).join("");

    drawer.querySelectorAll(".gif-item").forEach(item => {
      item.addEventListener("click", async () => {
        const gifUrl = item.getAttribute("data-url");
        drawer.style.display = "none";
        await this.sendMessage(gifUrl, null);
      });
    });
  },

  async fetchMessages(forceScrollSmooth = false, forceRender = false) {
    const feedContainer = document.getElementById("chatFeed");
    if (!feedContainer) return;

    if (this.isFetching) {
      this.pendingFetch = {
        forceScrollSmooth: Boolean(this.pendingFetch?.forceScrollSmooth || forceScrollSmooth),
        forceRender: Boolean(this.pendingFetch?.forceRender || forceRender)
      };
      return;
    }

    this.isFetching = true;
    try {
      const markRead = this.isChatViewActive() ? 1 : 0;
      const res = await API_CONFIG.request(`/messages?mark_read=${markRead}`, "GET");
      const paginatedData = res.messages || res.data || {};
      const messagesList = paginatedData.data || paginatedData || [];

      this.hasLoadedOnce = true;
      this.lastMessagesCache = Array.isArray(messagesList) ? messagesList : [];
      this.lastPinnedCache = Array.isArray(res.pinned_messages) ? res.pinned_messages : [];

      this.renderPinnedNotices(this.lastPinnedCache);

      // Pause overwriting feed while user is actively inline-editing or confirming a delete
      if (!forceRender && (this.editingMessageId !== null || this.confirmDeleteId !== null)) {
        return;
      }

      this.renderMessagesFeed(this.lastMessagesCache, forceScrollSmooth);
    } catch (err) {
      console.error("Failed to fetch chat messages:", err);
      const errMsg = err?.data?.message || err?.message || "Failed to synchronize comms stream.";
      if (!this.hasLoadedOnce) {
        feedContainer.innerHTML = `
          <div style="text-align:center; padding:24px;">
            <div style="color:var(--sk-acc); font-family:'Orbitron',sans-serif; font-size:12px; font-weight:800; margin-bottom:10px;">
              COMMS SYNC INTERRUPTED: ${this.escapeHtml(errMsg)}
            </div>
            <button type="button" id="retryChatSyncBtn" class="sakuga-btn sakuga-btn--sm">RETRY SYNC</button>
          </div>
        `;
        const retryBtn = document.getElementById("retryChatSyncBtn");
        if (retryBtn) {
          retryBtn.addEventListener("click", () => this.fetchMessages(true, true));
        }
        this.notify(errMsg, "error");
      }
    } finally {
      this.isFetching = false;
      if (this.pendingFetch) {
        const next = this.pendingFetch;
        this.pendingFetch = null;
        this.fetchMessages(next.forceScrollSmooth, next.forceRender);
      }
    }
  },

  renderMessagesFeed(messagesList, forceScrollSmooth = false) {
    const feedContainer = document.getElementById("chatFeed");
    if (!feedContainer) return;

    if (!Array.isArray(messagesList) || messagesList.length === 0) {
      feedContainer.innerHTML = `<div style="text-align:center; color:var(--text-dim); padding:20px;">No comms recorded yet. Start the transmission!</div>`;
      return;
    }

    const currentUser = JSON.parse(localStorage.getItem("flatcrew_user") || "{}");
    const sortedMessages = [...messagesList].reverse();
    const wasAtBottom = feedContainer.scrollHeight - feedContainer.scrollTop <= feedContainer.clientHeight + 60;

    feedContainer.innerHTML = sortedMessages.map(msg => {
      const isMe = Number(msg.user_id) === Number(currentUser.id);
      const senderName = this.escapeHtml(msg.user?.name || `Operator #${msg.user_id}`);
      const roomNo = msg.user?.room_no ? `(Room: ${this.escapeHtml(msg.user.room_no)})` : "";
      const timeStr = msg.created_at ? new Date(msg.created_at).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" }) : "";
      const editedBadge = msg.edited_at
        ? `<span style="margin-left:6px; font-size:9px; color:var(--sk-pri); font-weight:700;">(edited)</span>`
        : "";

      const isPinned = Boolean(msg.is_pinned);
      const pinBtnHtml = `<button type="button" class="pin-msg-btn" data-id="${msg.id}" style="margin-left:6px; background:var(--sk-card); border:1.5px solid var(--sk-ink); color:${isPinned ? "var(--sk-acc)" : "var(--sk-ink-dim)"}; font-size:9px; font-weight:700; padding:1px 6px; cursor:pointer; font-family:'Orbitron',sans-serif;">${isPinned ? "📌 UNPIN" : "📌 PIN"}</button>`;

      let ownerActionsHtml = "";
      if (isMe) {
        if (Number(this.confirmDeleteId) === Number(msg.id)) {
          ownerActionsHtml = `
            <button type="button" class="confirm-del-btn" data-id="${msg.id}" style="margin-left:6px; background:var(--sk-acc); border:1.5px solid var(--sk-ink); color:#ffffff; font-size:9px; font-weight:800; padding:1px 6px; cursor:pointer; font-family:'Orbitron',sans-serif;">CONFIRM DEL</button>
            <button type="button" class="cancel-del-btn" data-id="${msg.id}" style="margin-left:4px; background:var(--sk-card); border:1.5px solid var(--sk-ink); color:var(--sk-ink); font-size:9px; font-weight:700; padding:1px 6px; cursor:pointer; font-family:'Orbitron',sans-serif;">CANCEL</button>
          `;
        } else {
          ownerActionsHtml = `
            <button type="button" class="edit-msg-btn" data-id="${msg.id}" style="margin-left:6px; background:var(--sk-card); border:1.5px solid var(--sk-ink); color:var(--sk-pri); font-size:9px; font-weight:700; padding:1px 6px; cursor:pointer; font-family:'Orbitron',sans-serif;">EDIT</button>
            <button type="button" class="del-msg-btn" data-id="${msg.id}" style="margin-left:4px; background:var(--sk-card); border:1.5px solid var(--sk-ink); color:var(--sk-acc); font-size:9px; font-weight:700; padding:1px 6px; cursor:pointer; font-family:'Orbitron',sans-serif;">DEL</button>
          `;
        }
      }

      let bodyText = msg.body || "";
      let mediaHtml = "";

      const isDirectGifUrl = /^https?:\/\/.*\.(gif|webp|png|jpg|jpeg)(\?.*)?$/i.test(bodyText.trim());
      if (isDirectGifUrl) {
        mediaHtml += `<div style="margin-top:4px;"><img src="${this.escapeHtml(bodyText.trim())}" alt="GIF" style="max-width:220px; border:2px solid var(--sk-ink); display:block;"></div>`;
        bodyText = "";
      }

      if (msg.media_url) {
        const apiOrigin = API_CONFIG.BASE_URL.replace(/\/api\/?$/, "");
        let cleanUrl = msg.media_url;
        if (cleanUrl.startsWith("/storage")) {
          cleanUrl = `${apiOrigin}${cleanUrl}`;
        }

        const mType = msg.media_type || "";
        if (mType === "audio" || cleanUrl.match(/\.(mp3|wav|webm|ogg|m4a)$/i)) {
          mediaHtml += `
            <div style="margin-top:6px;">
              <audio controls preload="metadata" style="height:34px; width:220px;">
                <source src="${this.escapeHtml(cleanUrl)}">
                Audio not supported.
              </audio>
            </div>`;
        } else {
          mediaHtml += `
            <div style="margin-top:6px;">
              <a href="${this.escapeHtml(cleanUrl)}" target="_blank" rel="noopener">
                <img src="${this.escapeHtml(cleanUrl)}" alt="Attachment" onerror="this.onerror=null; this.src='https://via.placeholder.com/200x120/eae6dc/111318?text=Media';" style="max-width:220px; max-height:200px; border:2px solid var(--sk-ink); display:block; object-fit:cover;">
              </a>
            </div>`;
        }
      }

      let bubbleContentHtml = "";
      if (Number(this.editingMessageId) === Number(msg.id)) {
        bubbleContentHtml = `
          <form class="chat-edit-form" data-id="${msg.id}" style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
            <input type="text" class="sakuga-input chat-edit-input" value="${this.escapeHtml(msg.body || "")}" maxlength="1000" style="min-width:190px; padding:6px 8px; font-size:12px; margin-bottom:0;" ${msg.media_url ? "" : "required"}>
            <button type="submit" class="sakuga-btn sakuga-btn--sm">SAVE</button>
            <button type="button" class="sakuga-btn sakuga-btn--ghost sakuga-btn--sm cancel-edit-btn">CANCEL</button>
          </form>
        `;
      } else {
        bubbleContentHtml = `
          ${bodyText ? `<div style="line-height: 1.45;">${this.escapeHtml(bodyText)}</div>` : ""}
          ${mediaHtml}
        `;
      }

      const reactions = Array.isArray(msg.reaction_summary) ? msg.reaction_summary : [];
      const reactionPillsHtml = reactions.map(r => {
        const userReacted = Array.isArray(r.user_ids) && r.user_ids.includes(Number(currentUser.id));
        const tooltip = Array.isArray(r.users) ? this.escapeHtml(r.users.join(", ")) : "";
        return `
          <button type="button" class="react-pill-btn" data-id="${msg.id}" data-emoji="${this.escapeHtml(r.emoji)}" title="${tooltip}"
            style="background:${userReacted ? "#dbeafe" : "var(--sk-card)"}; border:1.5px solid ${userReacted ? "var(--sk-pri)" : "var(--sk-ink)"}; padding:1px 6px; font-size:11px; font-weight:700; cursor:pointer; color:var(--sk-ink);">
            ${this.escapeHtml(r.emoji)} ${Number(r.count || 0)}
          </button>`;
      }).join("");

      const isPickerOpen = Number(this.openReactionPickerId) === Number(msg.id);
      const pickerHtml = isPickerOpen
        ? `<div style="display:flex; gap:4px; margin-top:4px; padding:4px 6px; border:1.5px solid var(--sk-ink); background:var(--sk-surface-alt);">
            ${this.supportedEmojis.map(emoji => `<button type="button" class="react-pill-btn" data-id="${msg.id}" data-emoji="${emoji}" style="background:var(--sk-card); border:1px solid var(--sk-ink); padding:2px 6px; font-size:12px; cursor:pointer;">${emoji}</button>`).join("")}
          </div>`
        : "";

      const seenList = Array.isArray(msg.seen_by) ? msg.seen_by : [];
      let seenHtml = "";
      if (seenList.length > 0) {
        const names = seenList.slice(0, 3).map(s => this.escapeHtml(s.name));
        const extra = seenList.length > 3 ? ` +${seenList.length - 3}` : "";
        seenHtml = `<div style="font-size:10px; color:var(--sk-ok); font-weight:600; margin-top:3px;">✓✓ Seen by ${names.join(", ")}${extra}</div>`;
      }

      return `
        <div style="display: flex; flex-direction: column; align-items: ${isMe ? "flex-end" : "flex-start"}; margin-bottom: 16px;">
          <div style="font-size: 11px; font-weight: 700; font-family: 'Orbitron', sans-serif; color: var(--sk-ink-dim); margin-bottom: 4px; display:flex; align-items:center; flex-wrap:wrap;">
            <span>${senderName} ${roomNo}</span>
            <span style="font-size: 9px; margin-left: 6px;">${timeStr}</span>
            ${editedBadge}
            ${pinBtnHtml}
            ${ownerActionsHtml}
          </div>
          <div style="max-width: 78%; padding: 10px 14px; background: ${isMe ? "#e8f0fe" : "var(--sk-card)"}; border: 2px solid var(--sk-ink); box-shadow: 3px 3px 0 ${isMe ? "var(--sk-pri)" : "var(--sk-ink)"}; color: var(--sk-ink); font-size: 13px; word-break: break-word;">
            ${bubbleContentHtml}
          </div>
          <div style="display:flex; align-items:center; gap:4px; flex-wrap:wrap; margin-top:5px;">
            ${reactionPillsHtml}
            <button type="button" class="react-toggle-btn" data-id="${msg.id}" title="Add reaction"
              style="background:var(--sk-surface-alt); border:1.5px solid var(--sk-ink); padding:1px 6px; font-size:10px; font-weight:800; cursor:pointer; color:var(--sk-ink-dim);">+ 😀</button>
          </div>
          ${pickerHtml}
          ${seenHtml}
        </div>
      `;
    }).join("");

    this.bindFeedItemEvents(feedContainer);

    if (forceScrollSmooth) {
      this.scrollToBottom(true);
    } else if (wasAtBottom) {
      this.scrollToBottom(false);
    }
  },

  bindFeedItemEvents(feedContainer) {
    feedContainer.querySelectorAll(".pin-msg-btn").forEach(btn => {
      btn.addEventListener("click", () => this.togglePin(btn.getAttribute("data-id")));
    });

    feedContainer.querySelectorAll(".edit-msg-btn").forEach(btn => {
      btn.addEventListener("click", () => {
        this.confirmDeleteId = null;
        this.editingMessageId = Number(btn.getAttribute("data-id"));
        this.renderMessagesFeed(this.lastMessagesCache, false);
        const input = feedContainer.querySelector(".chat-edit-input");
        if (input) input.focus();
      });
    });

    feedContainer.querySelectorAll(".cancel-edit-btn").forEach(btn => {
      btn.addEventListener("click", () => {
        this.editingMessageId = null;
        this.renderMessagesFeed(this.lastMessagesCache, false);
      });
    });

    feedContainer.querySelectorAll(".chat-edit-form").forEach(form => {
      form.addEventListener("submit", async (e) => {
        e.preventDefault();
        const id = form.getAttribute("data-id");
        const input = form.querySelector(".chat-edit-input");
        const newBody = input ? input.value.trim() : "";
        await this.updateMessage(id, newBody);
      });
    });

    feedContainer.querySelectorAll(".del-msg-btn").forEach(btn => {
      btn.addEventListener("click", () => {
        this.editingMessageId = null;
        this.confirmDeleteId = Number(btn.getAttribute("data-id"));
        this.renderMessagesFeed(this.lastMessagesCache, false);
      });
    });

    feedContainer.querySelectorAll(".cancel-del-btn").forEach(btn => {
      btn.addEventListener("click", () => {
        this.confirmDeleteId = null;
        this.renderMessagesFeed(this.lastMessagesCache, false);
      });
    });

    feedContainer.querySelectorAll(".confirm-del-btn").forEach(btn => {
      btn.addEventListener("click", async () => {
        const id = btn.getAttribute("data-id");
        await this.deleteMessage(id);
      });
    });

    feedContainer.querySelectorAll(".react-toggle-btn").forEach(btn => {
      btn.addEventListener("click", () => {
        const id = Number(btn.getAttribute("data-id"));
        this.openReactionPickerId = this.openReactionPickerId === id ? null : id;
        this.renderMessagesFeed(this.lastMessagesCache, false);
      });
    });

    feedContainer.querySelectorAll(".react-pill-btn").forEach(btn => {
      btn.addEventListener("click", async () => {
        const id = btn.getAttribute("data-id");
        const emoji = btn.getAttribute("data-emoji");
        this.openReactionPickerId = null;
        await this.toggleReaction(id, emoji);
      });
    });
  },

  renderPinnedNotices(pinnedList) {
    const bar = document.getElementById("pinnedNoticesBar");
    if (!bar) return;

    if (!Array.isArray(pinnedList) || pinnedList.length === 0) {
      bar.style.display = "none";
      bar.innerHTML = "";
      return;
    }

    bar.style.display = "block";
    bar.innerHTML = `<div style="font-family:'Orbitron',sans-serif; font-size:10px; font-weight:800; color:var(--sk-acc); margin-bottom:6px; letter-spacing:1px;">📌 PINNED NOTICES</div>`
      + pinnedList.map(msg => {
        const author = this.escapeHtml(msg.user?.name || `Operator #${msg.user_id}`);
        const text = this.escapeHtml(msg.body || (msg.media_url ? `[${(msg.media_type || "media").toUpperCase()} ATTACHMENT]` : ""));
        const unpinBtn = `<button type="button" class="pin-msg-btn" data-id="${msg.id}" style="margin-left:8px; background:var(--sk-card); border:1.5px solid var(--sk-acc); color:var(--sk-acc); font-size:9px; font-weight:700; padding:2px 6px; cursor:pointer;">UNPIN</button>`;
        return `<div style="font-size:12px; color:var(--sk-ink); display:flex; justify-content:space-between; align-items:center; padding:2px 0;"><span><strong style="color:var(--sk-pri);">${author}:</strong> ${text}</span>${unpinBtn}</div>`;
      }).join("");

    bar.querySelectorAll(".pin-msg-btn").forEach(btn => {
      btn.addEventListener("click", () => this.togglePin(btn.getAttribute("data-id")));
    });
  },

  async togglePin(messageId) {
    if (!messageId) return;
    try {
      const res = await API_CONFIG.request(`/messages/${messageId}/pin`, "PATCH");
      this.notify(res?.message || "Notice pin updated.", "success");
      await this.fetchMessages(false, true);
    } catch (err) {
      console.error("Failed to toggle notice pin:", err);
      this.notify(err?.data?.message || "Failed to update notice pin.", "error");
    }
  },

  async updateMessage(messageId, body) {
    if (!messageId) return;
    try {
      await API_CONFIG.request(`/messages/${messageId}`, "PATCH", { body });
      this.editingMessageId = null;
      this.notify("Message updated.", "success");
      await this.fetchMessages(false, true);
    } catch (err) {
      console.error("Failed to update message:", err);
      this.notify(err?.data?.errors?.body?.[0] || err?.data?.message || "Failed to update message.", "error");
    }
  },

  async deleteMessage(messageId) {
    if (!messageId) return;
    try {
      await API_CONFIG.request(`/messages/${messageId}`, "DELETE");
      this.confirmDeleteId = null;
      this.notify("Message deleted.", "success");
      await this.fetchMessages(false, true);
    } catch (err) {
      console.error("Failed to delete message:", err);
      this.notify(err?.data?.message || "Failed to delete message.", "error");
    }
  },

  async toggleReaction(messageId, emoji) {
    if (!messageId || !emoji) return;
    try {
      await API_CONFIG.request(`/messages/${messageId}/reactions`, "POST", { emoji });
      await this.fetchMessages(false, true);
    } catch (err) {
      console.error("Failed to toggle reaction:", err);
      this.notify(err?.data?.message || "Failed to update reaction.", "error");
    }
  },

  scrollToBottom(smooth = true) {
    const feedContainer = document.getElementById("chatFeed");
    if (!feedContainer) return;

    feedContainer.scrollTo({
      top: feedContainer.scrollHeight,
      behavior: smooth ? "smooth" : "auto"
    });

    feedContainer.querySelectorAll("img").forEach(img => {
      if (!img.complete) {
        img.addEventListener("load", () => {
          feedContainer.scrollTo({
            top: feedContainer.scrollHeight,
            behavior: smooth ? "smooth" : "auto"
          });
        }, { once: true });
      }
    });
  },

  async sendMessage(body, mediaFile) {
    try {
      const formData = new FormData();
      if (body) formData.append("body", body);

      if (mediaFile) {
        formData.append("media", mediaFile);
        const lowerName = (mediaFile.name || "").toLowerCase();
        const isAudio = (mediaFile.type && mediaFile.type.startsWith("audio/"))
          || /\.(webm|mp3|wav|ogg|m4a)$/.test(lowerName);
        const isGif = mediaFile.type === "image/gif" || lowerName.endsWith(".gif");
        formData.append("media_type", isAudio ? "audio" : (isGif ? "gif" : "image"));
      }

      await API_CONFIG.request("/messages", "POST", formData, true);

      const chatSection = document.getElementById("view-chat");
      if (chatSection && !chatSection.classList.contains("active") && window.FlatcrewHUD?.activateView) {
        window.FlatcrewHUD.activateView("view-chat");
      }

      await this.fetchMessages(true, true);
      return true;
    } catch (err) {
      console.error("Transmission Error:", err);
      const errMsg = err?.data?.errors?.media?.[0]
        || err?.data?.errors?.body?.[0]
        || err?.data?.message
        || err?.message
        || "Failed to transmit message. Check file size/format.";
      this.notify(errMsg, "error");
      return false;
    }
  },

  notify(message, type = "info") {
    if (typeof window.showSakugaToast === "function") {
      window.showSakugaToast(message, type);
    } else {
      console.warn(`[Sakuga ${type}]`, message);
    }
  },

  escapeHtml(text) {
    const map = { "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#039;" };
    return String(text ?? "").replace(/[&<>"']/g, m => map[m]);
  },

  updateAttachButtonLabel(fileInput) {
    const attachBtn = document.getElementById("attachBtn");
    const fileLabel = document.getElementById("fileLabel");
    const hasFile = Boolean(fileInput && fileInput.files && fileInput.files.length > 0);
    const fileName = hasFile ? fileInput.files[0].name : "";
    const shortName = fileName.length > 12 ? `${fileName.substring(0, 12)}...` : fileName;

    if (attachBtn) {
      attachBtn.textContent = hasFile ? `📎 ${shortName}` : "📎 FILE";
      attachBtn.title = hasFile ? fileName : "Attach image, GIF, or audio";
    }
    if (fileLabel) {
      fileLabel.textContent = hasFile ? `📎 ${shortName}` : "📎 Media";
    }
  },

  async toggleVoiceRecording() {
    const voiceBtn = document.getElementById("voiceRecordBtn");
    if (!voiceBtn) return;

    if (!this.isRecording) {
      try {
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        this.mediaRecorder = new MediaRecorder(stream);
        this.audioChunks = [];

        this.mediaRecorder.ondataavailable = (e) => {
          if (e.data.size > 0) this.audioChunks.push(e.data);
        };

        this.mediaRecorder.onstop = async () => {
          const audioBlob = new Blob(this.audioChunks, { type: "audio/webm" });
          const audioFile = new File([audioBlob], `voice_${Date.now()}.webm`, { type: "audio/webm" });
          stream.getTracks().forEach(track => track.stop());
          await this.sendMessage("", audioFile);
        };

        this.mediaRecorder.start();
        this.isRecording = true;
        voiceBtn.textContent = "⏹️ STOP & SEND";
        voiceBtn.style.background = "var(--sk-acc)";
        voiceBtn.style.color = "#ffffff";
        voiceBtn.style.borderColor = "var(--sk-ink)";
      } catch (err) {
        this.notify("Microphone access denied or unavailable.", "error");
      }
    } else {
      this.mediaRecorder.stop();
      this.isRecording = false;
      voiceBtn.textContent = "🎙️ VOICE";
      voiceBtn.style.background = "";
      voiceBtn.style.color = "";
      voiceBtn.style.borderColor = "";
    }
  },

  bindEvents() {
    if (this.eventsBound) return;
    this.eventsBound = true;

    const chatForm = document.getElementById("chatForm");
    const fileInput = document.getElementById("chatMediaFile");
    const attachBtn = document.getElementById("attachBtn");

    if (attachBtn && fileInput) {
      attachBtn.addEventListener("click", () => fileInput.click());
    }

    if (fileInput) {
      fileInput.addEventListener("change", () => {
        this.updateAttachButtonLabel(fileInput);
      });
    }

    if (chatForm) {
      chatForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        e.stopPropagation();
        const input = document.getElementById("chatInput");
        const submitBtn = chatForm.querySelector('button[type="submit"]');

        const body = input ? input.value.trim() : "";
        const mediaFile = (fileInput && fileInput.files && fileInput.files[0]) ? fileInput.files[0] : null;

        if (!body && !mediaFile) return;

        if (submitBtn) submitBtn.disabled = true;
        const sent = await this.sendMessage(body, mediaFile);
        if (submitBtn) submitBtn.disabled = false;

        if (sent) {
          if (input) input.value = "";
          if (fileInput) fileInput.value = "";
          this.updateAttachButtonLabel(fileInput);
        }
      });
    }

    const voiceBtn = document.getElementById("voiceRecordBtn");
    if (voiceBtn) {
      voiceBtn.addEventListener("click", () => this.toggleVoiceRecording());
    }

    const gifToggleBtn = document.getElementById("gifToggleBtn");
    const gifDrawer = document.getElementById("gifDrawer");
    if (gifToggleBtn && gifDrawer) {
      gifToggleBtn.addEventListener("click", () => {
        gifDrawer.style.display = gifDrawer.style.display === "grid" ? "none" : "grid";
      });
    }

    document.querySelectorAll(".quick-chip").forEach(chip => {
      chip.addEventListener("click", () => {
        const input = document.getElementById("chatInput");
        if (input) {
          input.value = chip.getAttribute("data-text");
          input.focus();
        }
      });
    });
  },

  startPolling() {
    if (this.pollInterval) {
      clearInterval(this.pollInterval);
    }
    this.pollInterval = setInterval(() => {
      if (this.isChatViewActive()) {
        this.fetchMessages();
      }
    }, 5000);
  }
};

document.addEventListener("DOMContentLoaded", () => {
  if (localStorage.getItem("flatcrew_token")) {
    ChatManager.init();
  }
});
