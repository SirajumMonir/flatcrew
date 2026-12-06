/* Community Chat, Voice Recorder & GIF Tactical Comms Module */
const ChatManager = {
  pollInterval: null,
  mediaRecorder: null,
  audioChunks: [],
  isRecording: false,

  presetGifs: [
    { label: "Approved ⚡", url: "https://media.giphy.com/media/111ebonMs90YLu/giphy.gif" },
    { label: "Bazar Done 🛒", url: "https://media.giphy.com/media/l0MYt5jPR6QX5pnqM/giphy.gif" },
    { label: "Hungry / Meal 🍽️", url: "https://media.giphy.com/media/3o7TKtnuHOHHUjR38Y/giphy.gif" },
    { label: "Money / Deposit 💰", url: "https://media.giphy.com/media/67ThRZlYBvibtdF9JH/giphy.gif" },
    { label: "Alert / Issue 🔥", url: "https://media.giphy.com/media/QMHoU66sBXqqLqYvGO/giphy.gif" },
    { label: "GG / Nice 🎯", url: "https://media.giphy.com/media/artj92V8o75VPL7AeQ/giphy.gif" }
  ],

  async init() {
    await this.fetchMessages();
    this.renderGifDrawer();
    this.bindEvents();
    this.startPolling();
  },

  renderGifDrawer() {
    const drawer = document.getElementById("gifDrawer");
    if (!drawer) return;

    drawer.innerHTML = this.presetGifs.map(gif => `
      <div class="gif-item" data-url="${gif.url}" style="cursor:pointer; border:1px solid rgba(0,240,255,0.25); border-radius:6px; overflow:hidden; background:#050811; text-align:center;">
        <img src="${gif.url}" alt="${gif.label}" style="width:100%; height:70px; object-fit:cover; display:block;">
        <div style="font-size:10px; padding:4px; color:var(--accent-cyan); font-family:'Orbitron',sans-serif;">${gif.label}</div>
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

  async fetchMessages() {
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
      const sortedMessages = [...messagesList].reverse();
      const wasAtBottom = feedContainer.scrollHeight - feedContainer.scrollTop <= feedContainer.clientHeight + 60;

      feedContainer.innerHTML = sortedMessages.map(msg => {
        const isMe = msg.user_id === currentUser.id;
        const senderName = msg.user?.name || `Operator #${msg.user_id}`;
        const roomNo = msg.user?.room_no ? `(Room: ${msg.user.room_no})` : "";
        const timeStr = msg.created_at ? new Date(msg.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : "";

        let bodyText = msg.body || "";
        let mediaHtml = "";

        const isDirectGifUrl = /^https?:\/\/.*\.(gif|webp|png|jpg|jpeg)(\?.*)?$/i.test(bodyText.trim());
        if (isDirectGifUrl) {
          mediaHtml += `<div style="margin-top:4px;"><img src="${bodyText.trim()}" alt="GIF" style="max-width:220px; border-radius:6px; border:1px solid rgba(0,240,255,0.4); display:block;"></div>`;
          bodyText = "";
        }

        if (msg.media_url) {
          let cleanUrl = msg.media_url;
          if (cleanUrl.startsWith("/storage")) {
            cleanUrl = `http://127.0.0.1:8000${cleanUrl}`;
          }

          const mType = msg.media_type || "";
          if (mType === "audio" || cleanUrl.match(/\.(mp3|wav|webm|ogg)$/i)) {
            mediaHtml += `
              <div style="margin-top:6px;">
                <audio controls preload="metadata" style="height:34px; width:220px; filter: invert(0.9) hue-rotate(150deg);">
                  <source src="${cleanUrl}">
                  Audio not supported.
                </audio>
              </div>`;
          } else {
            mediaHtml += `
              <div style="margin-top:6px;">
                <a href="${cleanUrl}" target="_blank">
                  <img src="${cleanUrl}" alt="Attachment" onerror="this.onerror=null; this.src='https://via.placeholder.com/200x120/0a0f1d/00f0ff?text=Media';" style="max-width:220px; max-height:200px; border-radius:6px; border:1px solid rgba(0,240,255,0.35); display:block; object-fit:cover;">
                </a>
              </div>`;
          }
        }

        return `
          <div style="display: flex; flex-direction: column; align-items: ${isMe ? 'flex-end' : 'flex-start'}; margin-bottom: 16px;">
            <div style="font-size: 11px; font-family: 'Orbitron', sans-serif; color: var(--text-dim); margin-bottom: 4px;">
              ${senderName} ${roomNo} <span style="font-size: 9px; margin-left: 6px;">${timeStr}</span>
            </div>
            <div style="max-width: 75%; padding: 10px 14px; background: ${isMe ? 'rgba(0, 240, 255, 0.12)' : 'rgba(255, 255, 255, 0.05)'}; border: 1px solid ${isMe ? 'var(--accent-cyan)' : 'rgba(255, 255, 255, 0.12)'}; border-radius: 8px; color: #fff; font-size: 13px; word-break: break-word;">
              ${bodyText ? `<div style="line-height: 1.4;">${escapeHtml(bodyText)}</div>` : ''}
              ${mediaHtml}
            </div>
          </div>
        `;
      }).join("");

      if (wasAtBottom) {
        feedContainer.scrollTop = feedContainer.scrollHeight;
      }
    } catch (err) {
      console.error("Failed to fetch chat messages:", err);
    }
  },

  async sendMessage(body, mediaFile) {
    try {
      const formData = new FormData();
      if (body) formData.append("body", body);
      
      if (mediaFile) {
        formData.append("media", mediaFile);
        const isAudio = mediaFile.type.startsWith("audio/") || mediaFile.name.endsWith(".webm") || mediaFile.name.endsWith(".mp3");
        formData.append("media_type", isAudio ? "audio" : "image");
      }

      const token = localStorage.getItem("flatcrew_token");
      const res = await fetch("http://127.0.0.1:8000/api/messages", {
        method: "POST",
        headers: {
          "Authorization": `Bearer ${token}`,
          "Accept": "application/json"
        },
        body: formData
      });

      const data = await res.json();
      if (!res.ok) throw data;

      await this.fetchMessages();
      const feedContainer = document.getElementById("chatFeed");
      if (feedContainer) feedContainer.scrollTop = feedContainer.scrollHeight;
    } catch (err) {
      console.error("Transmission Error:", err);
      alert(err.message || err.message?.media?.[0] || "Failed to transmit message. Check file size/format.");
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
        voiceBtn.style.background = "#ff0055";
        voiceBtn.style.color = "#fff";
        voiceBtn.style.borderColor = "#ff0055";
      } catch (err) {
        alert("Microphone access denied or unavailable.");
      }
    } else {
      this.mediaRecorder.stop();
      this.isRecording = false;
      voiceBtn.textContent = "🎙️ VOICE";
      voiceBtn.style.background = "rgba(255, 184, 0, 0.12)";
      voiceBtn.style.color = "var(--accent-amber)";
      voiceBtn.style.borderColor = "var(--accent-amber)";
    }
  },

  bindEvents() {
    const chatForm = document.getElementById("chatForm");
    if (chatForm) {
      chatForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        const input = document.getElementById("chatInput");
        const fileInput = document.getElementById("chatMediaFile");
        
        const body = input ? input.value.trim() : "";
        const mediaFile = (fileInput && fileInput.files && fileInput.files[0]) ? fileInput.files[0] : null;

        if (!body && !mediaFile) return;

        // Clear inputs immediately
        if (input) input.value = "";
        if (fileInput) fileInput.value = "";
        const fileLabel = document.getElementById("fileLabel");
        if (fileLabel) fileLabel.textContent = "📎 Media";

        await this.sendMessage(body, mediaFile);
      });
    }

    const fileInput = document.getElementById("chatMediaFile");
    if (fileInput) {
      fileInput.addEventListener("change", () => {
        const fileLabel = document.getElementById("fileLabel");
        if (fileLabel) {
          fileLabel.textContent = fileInput.files.length > 0
            ? `📎 ${fileInput.files[0].name.substring(0, 10)}...`
            : "📎 Media";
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