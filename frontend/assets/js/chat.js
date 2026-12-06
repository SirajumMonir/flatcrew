/* Community Chat, Voice Recorder & GIF Tactical Comms Module */
const ChatManager = {
  pollInterval: null,
  mediaRecorder: null,
  audioChunks: [],
  isRecording: false,
  eventsBound: false,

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

  async fetchMessages(forceScrollSmooth = false) {
    const feedContainer = document.getElementById("chatFeed");
    if (!feedContainer) return;

    try {
      const res = await API_CONFIG.request("/messages", "GET");
      const paginatedData = res.messages || res.data || {};
      const messagesList = paginatedData.data || paginatedData || [];

      if (!Array.isArray(messagesList) || messagesList.length === 0) {
        feedContainer.innerHTML = `<div style="text-align:center; color:var(--text-dim); padding:20px;">No comms recorded yet. Start the transmission!</div>`;
        return;
      }

      const currentUser = JSON.parse(localStorage.getItem("flatcrew_user") || "{}");
      const isManager = currentUser.role === "manager";
      this.renderPinnedNotices(res.pinned_messages || [], isManager);

      const sortedMessages = [...messagesList].reverse();
      const wasAtBottom = feedContainer.scrollHeight - feedContainer.scrollTop <= feedContainer.clientHeight + 60;

      feedContainer.innerHTML = sortedMessages.map(msg => {
        const isMe = msg.user_id === currentUser.id;
        const senderName = msg.user?.name || `Operator #${msg.user_id}`;
        const roomNo = msg.user?.room_no ? `(Room: ${msg.user.room_no})` : "";
        const timeStr = msg.created_at ? new Date(msg.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : "";
        const isPinned = Boolean(msg.is_pinned);
        const pinBtnHtml = isManager
          ? `<button type="button" class="pin-msg-btn" data-id="${msg.id}" style="margin-left:8px; background:var(--sk-card); border:1.5px solid var(--sk-ink); color:${isPinned ? 'var(--sk-acc)' : 'var(--sk-ink-dim)'}; font-size:9px; font-weight:700; padding:1px 6px; cursor:pointer; font-family:'Orbitron',sans-serif;">${isPinned ? '📌 UNPIN' : '📌 PIN'}</button>`
        : (isPinned ? `<span style="margin-left:8px; color:var(--sk-acc); font-size:9px; font-weight:800; font-family:'Orbitron',sans-serif;">📌 PINNED</span>` : "");

      let bodyText = msg.body || "";
      let mediaHtml = "";

      const isDirectGifUrl = /^https?:\/\/.*\.(gif|webp|png|jpg|jpeg)(\?.*)?$/i.test(bodyText.trim());
      if (isDirectGifUrl) {
        mediaHtml += `<div style="margin-top:4px;"><img src="${bodyText.trim()}" alt="GIF" style="max-width:220px; border:2px solid var(--sk-ink); display:block;"></div>`;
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
                  <source src="${cleanUrl}">
                  Audio not supported.
                </audio>
              </div>`;
        } else {
          mediaHtml += `
              <div style="margin-top:6px;">
                <a href="${cleanUrl}" target="_blank">
                  <img src="${cleanUrl}" alt="Attachment" onerror="this.onerror=null; this.src='https://via.placeholder.com/200x120/eae6dc/111318?text=Media';" style="max-width:220px; max-height:200px; border:2px solid var(--sk-ink); display:block; object-fit:cover;">
                </a>
              </div>`;
        }
      }

      return `
          <div style="display: flex; flex-direction: column; align-items: ${isMe ? 'flex-end' : 'flex-start'}; margin-bottom: 16px;">
            <div style="font-size: 11px; font-weight: 700; font-family: 'Orbitron', sans-serif; color: var(--sk-ink-dim); margin-bottom: 4px;">
              ${senderName} ${roomNo} <span style="font-size: 9px; margin-left: 6px;">${timeStr}</span>${pinBtnHtml}
            </div>
            <div style="max-width: 75%; padding: 10px 14px; background: ${isMe ? '#e8f0fe' : 'var(--sk-card)'}; border: 2px solid var(--sk-ink); box-shadow: 3px 3px 0 ${isMe ? 'var(--sk-pri)' : 'var(--sk-ink)'}; color: var(--sk-ink); font-size: 13px; word-break: break-word;">
              ${bodyText ? `<div style="line-height: 1.45;">${escapeHtml(bodyText)}</div>` : ''}
              ${mediaHtml}
            </div>
          </div>
        `;
    }).join("");

  feedContainer.querySelectorAll(".pin-msg-btn").forEach(btn => {
    btn.addEventListener("click", () => this.togglePin(btn.getAttribute("data-id")));
  });

  if(forceScrollSmooth) {
    this.scrollToBottom(true);
  } else if(wasAtBottom) {
    this.scrollToBottom(false);
  }
} catch (err) {
  console.error("Failed to fetch chat messages:", err);
}
  },

renderPinnedNotices(pinnedList, isManager) {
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
      const author = escapeHtml(msg.user?.name || `Operator #${msg.user_id}`);
      const text = escapeHtml(msg.body || (msg.media_url ? `[${(msg.media_type || "media").toUpperCase()} ATTACHMENT]` : ""));
      const unpinBtn = isManager
          ? `<button type="button" class="pin-msg-btn" data-id="${msg.id}" style="margin-left:8px; background:var(--sk-card); border:1.5px solid var(--sk-acc); color:var(--sk-acc); font-size:9px; font-weight:700; padding:2px 6px; cursor:pointer;">UNPIN</button>`
          : "";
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
    await this.fetchMessages();
  } catch (err) {
    console.error("Failed to toggle notice pin:", err);
    this.notify(err?.data?.message || "Unauthorized. Manager clearance required.", "error");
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

    await this.fetchMessages(true);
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
  this.pollInterval = setInterval(() => {
    const chatSection = document.getElementById("view-chat");
    if (chatSection && chatSection.classList.contains("active")) {
      this.fetchMessages();
    }
  }, 5000);
}
};

function escapeHtml(text) {
  const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
  return text.replace(/[&<>"']/g, m => map[m]);
}

document.addEventListener("DOMContentLoaded", () => {
  if (localStorage.getItem("flatcrew_token")) {
    ChatManager.init();
  }
});