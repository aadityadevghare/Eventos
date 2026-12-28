document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.getElementById('dsSidebar');
    const backdrop = document.getElementById('dsSidebarBackdrop');
    const toggleBtn = document.getElementById('dsSidebarToggle');

    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', () => {
            if (window.innerWidth < 992) {
                sidebar.classList.toggle('show');
                backdrop?.classList.toggle('show');
            } else {
                document.body.classList.toggle('sidebar-collapsed');
            }
        });
    }

    backdrop?.addEventListener('click', () => {
        sidebar?.classList.remove('show');
        backdrop.classList.remove('show');
    });

    // Reusable table live search helper: [data-table-search="tableId"]
    document.querySelectorAll('[data-table-search]').forEach((input) => {
        const tableId = input.getAttribute('data-table-search');
        const table = document.getElementById(tableId);
        if (!table) return;
        input.addEventListener('input', () => {
            const q = input.value.trim().toLowerCase();
            table.querySelectorAll('tbody tr').forEach((row) => {
                const txt = row.textContent.toLowerCase();
                row.style.display = txt.includes(q) ? '' : 'none';
            });
        });
    });

    // Confirmation dialog helper for forms/links with [data-confirm]
    document.querySelectorAll('[data-confirm]').forEach((el) => {
        el.addEventListener('click', (e) => {
            const msg = el.getAttribute('data-confirm') || 'Are you sure you want to proceed?';
            if (!window.confirm(msg)) {
                e.preventDefault();
            }
        });
    });

    // Auto-dismiss flash alerts after 6s
    document.querySelectorAll('.alert-auto-dismiss').forEach((alertEl) => {
        setTimeout(() => {
            const bsAlert = bootstrap.Alert.getOrCreateInstance(alertEl);
            bsAlert.close();
        }, 6000);
    });

    // Chatbot Widget Logic
    const chatFab = document.getElementById('dsChatbotFab');
    const chatPanel = document.getElementById('dsChatbotPanel');
    const chatClose = document.getElementById('dsChatbotClose');
    const chatExpandBtn = document.getElementById('dsChatbotExpandBtn');
    const chatNewBtn = document.getElementById('dsChatbotNewBtn');
    const chatHistoryBtn = document.getElementById('dsChatbotHistoryBtn');
    const chatHistoryDrawer = document.getElementById('dsChatbotHistoryDrawer');
    const chatHistoryClose = document.getElementById('dsChatbotHistoryClose');
    const chatThreadList = document.getElementById('dsChatbotThreadList');
    const chatReportDrawer = document.getElementById('dsChatbotReportDrawer');
    const chatReportTitle = document.getElementById('dsChatbotReportDrawerTitle');
    const chatReportBody = document.getElementById('dsChatbotReportBody');
    const chatReportPrint = document.getElementById('dsChatbotReportPrint');
    const chatReportPdf = document.getElementById('dsChatbotReportPdf');
    const chatReportClose = document.getElementById('dsChatbotReportClose');
    const chatForm = document.getElementById('dsChatbotForm');
    const chatInput = document.getElementById('dsChatbotInput');
    const chatSendBtn = document.getElementById('dsChatbotSendBtn');
    const chatMicBtn = document.getElementById('dsChatbotMicBtn');
    const chatAutoSpeakBtn = document.getElementById('dsChatbotAutoSpeakBtn');
    const chatVoiceStatus = document.getElementById('dsChatbotVoiceStatus');
    const chatMessages = document.getElementById('dsChatbotMessages');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const baseUrl = document.querySelector('meta[name="base-url"]')?.getAttribute('content') || '/';

    let activeThreadUid = null;
    let activeSpeechLocale = 'en-IN';
    let historyLoaded = false;
    let isSending = false;
    let autoSpeakEnabled = false;
    let activeSpeakBtn = null;
    let activeAudioEl = null;
    let speechVoices = [];
    const initialMessagesMarkup = chatMessages ? chatMessages.innerHTML : '';

    const setVoiceStatus = (msg) => {
        if (!chatVoiceStatus) return;
        const text = String(msg || '').trim();
        if (!text || text === 'Ready') {
            chatVoiceStatus.textContent = '';
            chatVoiceStatus.classList.add('d-none');
        } else {
            chatVoiceStatus.textContent = text;
            chatVoiceStatus.classList.remove('d-none');
        }
    };

    // =========================================================================
    // MULTILINGUAL TEXT-TO-SPEECH (PLAY / LISTEN) & SPEECH-TO-TEXT (MIC)
    // =========================================================================
    const isNeuralVoice = (v) => /natural|neural|online|google/i.test(v?.name || '');

    const scoreVoice = (v, locale) => {
        const name = (v.name || '').toLowerCase();
        const vl = (v.lang || '').toLowerCase();
        const langPrefix = locale.split('-')[0].toLowerCase();
        let s = 0;

        // Tier 1: True human-like Neural / Online Natural / Google WaveNet voices
        if (/natural|neural|online/.test(name)) s += 160;
        if (/google/.test(name)) s += 130;
        if (/uk english female/.test(name)) s += 45;
        if (/neerja|aarohi|swara|ananya|aria|jenny|sonia|natasha|libby|emma|samantha|ava|allison|claire|serena|nova/.test(name)) s += 55;
        if (/female|woman/.test(name)) s += 20;

        // Language match
        if (vl === locale.toLowerCase()) s += 24;
        else if (vl.startsWith(langPrefix + '-') || vl === langPrefix) s += 18;

        // Exclude harsh male & novelty desktop voices so fallback never flips gender/tone mid-conversation
        if (/\b(david|mark|ravi|hemant|george|richard|prabhat|madhur|rishi|aman|daniel|fred|ralph|albert|junior|bruce|bad\s+news|good\s+news|bahh|bells|boing|bubbles|cellos|wobble|jester|organ|superstar|trinoids|whisper|zarvox)\b/.test(name) && !isNeuralVoice(v)) s -= 200;
        if (/desktop|espeak/.test(name)) s -= 45;
        if (/\b(hazel|susan|heera|kalpana|zira)\b/.test(name) && !isNeuralVoice(v)) s -= 30;
        return s;
    };

    const populateVoiceDropdown = () => {
        // Automatic soft neural voice selection; no manual selector clutter
    };

    const loadSpeechVoices = () => {
        if (!('speechSynthesis' in window)) return [];
        speechVoices = window.speechSynthesis.getVoices() || [];
        populateVoiceDropdown();
        return speechVoices;
    };

    const ensureVoicesLoaded = () => new Promise((resolve) => {
        if (!('speechSynthesis' in window)) { resolve([]); return; }
        const existing = loadSpeechVoices();
        if (existing.length) { resolve(existing); return; }
        let settled = false;
        const done = () => {
            if (settled) return;
            settled = true;
            resolve(loadSpeechVoices());
        };
        window.speechSynthesis.addEventListener?.('voiceschanged', done, { once: true });
        setTimeout(done, 450);
    });

    if ('speechSynthesis' in window) {
        loadSpeechVoices();
        window.speechSynthesis.onvoiceschanged = loadSpeechVoices;
    }

    const cleanTextForSpeech = (rawText) => String(rawText || '')
        .replace(/```[\s\S]*?```/g, ' ')
        .replace(/`([^`]+)`/g, '$1')
        .replace(/\bOUTPLAY\b/g, 'Outplay')
        .replace(/[—–]+/g, ', ')
        .replace(/\|/g, ', ')
        .replace(/[-*_#>{}[\]]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();

    const detectSpeechLocale = (text) => {
        const s = String(text || '');
        if (/[\u0900-\u097F]/.test(s)) {
            if (/(^|[^\u0900-\u097FA-Za-z0-9_])(छ|छन्|छैन|तपाईं|मलाई|मेरो|कस्तो|नेपाली|गर्नुहोस्|दिनुहोस्|प्रतियोगिताको)(?=$|[^\u0900-\u097FA-Za-z0-9_])/.test(s)) {
                return 'ne-NP';
            }
            if (/\u0933/.test(s) || /(^|[^\u0900-\u097FA-Za-z0-9_])(आहे|आहेत|नाही|नाहीत|माझ्या|माझा|माझी|तुमचा|तुमची|तुमच्या|तुम्ही|मी|मला|काय|कसे|कशी|कसा|कधी|कुठे|सांगा|दाखवा|बघा|मिळवा|कळवा|स्पर्धा|नोंदणी|खर्च|अहवाल|मराठी|तयार|करा|करू|होय|माहिती|इव्हेंट|इव्हेंट्स|वेळापत्रक|प्रमाणपत्र|कृपया|येथे|धन्यवाद|नमस्कार|आणि|किंवा|साठी|मधील|पासून|शकता|हवे|झाले|आसा|म्हाका|कितें)(?=$|[^\u0900-\u097FA-Za-z0-9_])/.test(s)) {
                return 'mr-IN';
            }
            return 'hi-IN';
        }
        if (/[\u0980-\u09FF]/.test(s)) {
            return /[\u09F0\u09F1]|অসমীয়া|নমস্কাৰ|কেনেকুৱা|মোক|আপুনি/.test(s) ? 'as-IN' : 'bn-IN';
        }
        if (/[\u0A80-\u0AFF]/.test(s)) return 'gu-IN';
        if (/[\u0B80-\u0BFF]/.test(s)) return 'ta-IN';
        if (/[\u0C00-\u0C7F]/.test(s)) return 'te-IN';
        if (/[\u0C80-\u0CFF]/.test(s)) return 'kn-IN';
        if (/[\u0D00-\u0D7F]/.test(s)) return 'ml-IN';
        if (/[\u0A00-\u0A7F]/.test(s)) return 'pa-IN';
        if (/[\u0B00-\u0B7F]/.test(s)) return 'or-IN';
        if (/[\u0D80-\u0DFF]/.test(s)) return 'si-LK';
        if (/[\u0600-\u06FF]/.test(s)) {
            return /[\u0679\u067E\u0686\u0688\u0691\u0698\u06BA\u06BE\u06C1\u06D2]|سلام|کیسے|ہو|ہے/.test(s) ? 'ur-PK' : 'ar-SA';
        }
        if (/[\u3040-\u30FF]/.test(s)) return 'ja-JP';
        if (/[\uAC00-\uD7AF]/.test(s)) return 'ko-KR';
        if (/[\u4E00-\u9FAF]/.test(s)) return 'zh-CN';
        if (/[\u0E00-\u0E7F]/.test(s)) return 'th-TH';
        if (/[\u0400-\u04FF]/.test(s)) return 'ru-RU';
        if (/\b(kasa|kashi|aahe|aahet|ahe|nondani|spardha|kharch|ahwal|marathi|sanga|dakhva|kuthe|kevha|tumhi|majhya|koso|maka|tuka|kitem)\b/i.test(s)) return 'mr-IN';
        if (/\b(kem\s*cho|chhe|tame|tamne|kyare|majama)\b/i.test(s)) return 'gu-IN';
        if (/\b(vanakkam|eppo|enna|eppadi|sollunga|irukku|nanri)\b/i.test(s)) return 'ta-IN';
        if (/\b(namaskaram|ela\s+unnaru|cheppandi|dhanyavadalu)\b/i.test(s)) return 'te-IN';
        if (/\b(namaskara|hegiddira|yavaga|heli)\b/i.test(s)) return 'kn-IN';
        if (/\b(sughamano|enthu|eppol|parayu|nanni)\b/i.test(s)) return 'ml-IN';
        if (/\b(sat\s*sri\s*akal|kiven|tussi|tuhanu|veere)\b/i.test(s)) return 'pa-IN';
        if (/\b(nomoshkar|kemon\s+acho|dhonnobad)\b/i.test(s)) return 'bn-IN';
        if (/\b(kaise|kya|batao|banao|karo|chahiye|mujhe|namaste|hinglish|bhai|yaar|aaj|hai|hain|nahi|haan)\b/i.test(s)) return 'hi-IN';
        return 'en-IN';
    };

    const normalizeMarathiForDevanagariFallback = (text) => String(text || '')
        .replace(/ळ/g, 'ल')
        .replace(/ऱ/g, 'र')
        .replace(/ॲ/g, 'ए')
        .replace(/ऑ/g, 'ओ');

    const splitSpeechChunks = (text, maxLen = 175) => {
        const clean = String(text || '').trim();
        if (clean.length <= maxLen) return [clean];
        const sentences = clean.split(/(?<=[।.!?])\s+/);
        const chunks = [];
        let current = '';
        for (const part of sentences) {
            if ((current + ' ' + part).trim().length <= maxLen) {
                current = (current + ' ' + part).trim();
            } else {
                if (current) chunks.push(current);
                if (part.length <= maxLen) {
                    current = part;
                } else {
                    const subParts = part.split(/(?<=[,;:])\s+/);
                    let sub = '';
                    for (const sp of subParts) {
                        if ((sub + ' ' + sp).trim().length <= maxLen) {
                            sub = (sub + ' ' + sp).trim();
                        } else {
                            if (sub) chunks.push(sub);
                            sub = sp;
                        }
                    }
                    current = sub;
                }
            }
        }
        if (current) chunks.push(current);
        return chunks.length ? chunks : [clean];
    };

    let speechPlaybackToken = 0;

    const stopSpeaking = () => {
        speechPlaybackToken += 1;
        if (ttsAbortCtrl) {
            try { ttsAbortCtrl.abort(); } catch (_) {}
            ttsAbortCtrl = null;
        }
        if (activeAudioSource) {
            try { activeAudioSource.onended = null; activeAudioSource.stop(); } catch (_) {}
            activeAudioSource = null;
        }
        if (activeAudioEl) {
            activeAudioEl.pause();
            activeAudioEl.src = '';
            activeAudioEl = null;
        }
        if ('speechSynthesis' in window && (window.speechSynthesis.speaking || window.speechSynthesis.pending)) {
            window.speechSynthesis.cancel();
        }
        window.__opActiveUtterance = null;
        setVoiceStatus('');
        if (activeSpeakBtn) {
            activeSpeakBtn.classList.remove('is-speaking');
            activeSpeakBtn.innerHTML = '<i class="bi bi-volume-up-fill me-1"></i>Listen';
            activeSpeakBtn.setAttribute('aria-pressed', 'false');
            activeSpeakBtn = null;
        }
    };

    let lockedFallbackVoiceName = null;
    const pickSweetestVoice = (locale) => {
        const langPrefix = locale.split('-')[0].toLowerCase();
        const isIndicScript = locale !== 'en-IN' && !locale.startsWith('en-');
        if (!isIndicScript && lockedFallbackVoiceName) {
            const pinned = speechVoices.find((v) => v.name === lockedFallbackVoiceName);
            if (pinned) return { voice: pinned, isFallbackDevanagari: false };
        }

        const filterByLang = (target) => speechVoices.filter((v) => {
            const vl = (v.lang || '').toLowerCase();
            return vl === target.toLowerCase() || vl.startsWith(target.split('-')[0].toLowerCase() + '-') || vl === target.split('-')[0].toLowerCase();
        });

        const matching = filterByLang(locale);
        if (matching.length) {
            const chosen = matching.slice().sort((a, b) => scoreVoice(b, locale) - scoreVoice(a, locale))[0] || null;
            if (!isIndicScript && chosen) lockedFallbackVoiceName = chosen.name;
            return { voice: chosen, isFallbackDevanagari: false };
        }

        // Critical macOS/Chrome fix: if no mr-IN voice is installed, use Devanagari-compatible hi-IN instead of English
        if (langPrefix === 'mr') {
            const devanagariFallback = filterByLang('hi-IN');
            if (devanagariFallback.length) {
                const chosen = devanagariFallback.slice().sort((a, b) => scoreVoice(b, 'hi-IN') - scoreVoice(a, 'hi-IN'))[0] || null;
                return { voice: chosen, isFallbackDevanagari: true };
            }
        }

        const chosen = speechVoices.slice().sort((a, b) => scoreVoice(b, locale) - scoreVoice(a, locale))[0] || null;
        if (!isIndicScript && chosen) lockedFallbackVoiceName = chosen.name;
        return { voice: chosen, isFallbackDevanagari: false };
    };

    const speakWithBrowserVoice = async (spoken, triggerBtn) => {
        if (!('speechSynthesis' in window)) {
            if (activeSpeakBtn === triggerBtn) stopSpeaking();
            setVoiceStatus('Audio playback unavailable');
            return;
        }

        if (!speechVoices.length) {
            await ensureVoicesLoaded();
        }
        if (triggerBtn && activeSpeakBtn !== triggerBtn) return;

        // Only switch locale when message actually contains non-Latin script letters (Hindi/Marathi/Gujarati/Tamil/Telugu/etc.);
        // keep English, Hinglish, and Romanized replies on ONE locked voice so punctuation/currency never flips the voice!
        const hasNonLatinScript = /[\u0400-\u04FF\u0600-\u06FF\u0900-\u0DFF\u0E00-\u0E7F\u3040-\u30FF\u4E00-\u9FAF\uAC00-\uD7AF]/.test(spoken);
        const locale = hasNonLatinScript ? detectSpeechLocale(spoken) : 'en-IN';
        const { voice: bestVoice, isFallbackDevanagari } = pickSweetestVoice(locale);
        const natural = isNeuralVoice(bestVoice);
        const preparedText = isFallbackDevanagari ? normalizeMarathiForDevanagariFallback(spoken) : spoken;
        const chunks = (isFallbackDevanagari || preparedText.length > 220) ? splitSpeechChunks(preparedText) : [preparedText];
        const myToken = speechPlaybackToken;

        const speakChunkAt = (idx) => {
            if (myToken !== speechPlaybackToken || (triggerBtn && activeSpeakBtn !== triggerBtn)) {
                return;
            }
            if (idx >= chunks.length) {
                window.__opActiveUtterance = null;
                if (activeSpeakBtn === triggerBtn) stopSpeaking();
                setVoiceStatus('');
                return;
            }

            const utter = new SpeechSynthesisUtterance(chunks[idx]);
            utter.lang = bestVoice?.lang || (isFallbackDevanagari ? 'hi-IN' : locale);
            if (bestVoice) utter.voice = bestVoice;
            utter.rate = natural ? 0.90 : 0.86;
            utter.pitch = natural ? 0.96 : 0.88;
            utter.volume = natural ? 0.78 : 0.68;

            window.__opActiveUtterance = utter;

            utter.onend = () => {
                if (myToken !== speechPlaybackToken) return;
                speakChunkAt(idx + 1);
            };
            utter.onerror = () => {
                if (myToken !== speechPlaybackToken) return;
                window.__opActiveUtterance = null;
                if (activeSpeakBtn === triggerBtn) stopSpeaking();
                setVoiceStatus('');
            };

            try {
                if (window.speechSynthesis.paused) {
                    window.speechSynthesis.resume();
                }
                window.speechSynthesis.speak(utter);
            } catch (_) {
                if (activeSpeakBtn === triggerBtn) stopSpeaking();
                setVoiceStatus('Audio error — try again');
            }
        };

        speakChunkAt(0);
    };

    const ttsAudioCache = new Map();
    const SILENT_WAV_URI = 'data:audio/wav;base64,UklGRigAAABXQVZFZm10IBIAAAABAAEARKwAAIhYAQACABAAAABkYXRhAgAAAAEA';
    const persistentHtmlAudio = new Audio();
    const AudioCtxApi = window.AudioContext || window.webkitAudioContext;
    let sharedAudioCtx = null;
    let activeAudioSource = null;
    let ttsAbortCtrl = null;
    let activeBlobUrl = null;

    const unlockAudioCtx = () => {
        try {
            if (!persistentHtmlAudio.dataset.unlocked) {
                persistentHtmlAudio.src = SILENT_WAV_URI;
                persistentHtmlAudio.volume = 0.01;
                persistentHtmlAudio.play().then(() => {
                    if (persistentHtmlAudio.src === SILENT_WAV_URI) persistentHtmlAudio.pause();
                    persistentHtmlAudio.dataset.unlocked = '1';
                }).catch(() => {});
            }
        } catch (_) {}

        if (!AudioCtxApi) return null;
        try {
            if (!sharedAudioCtx) {
                sharedAudioCtx = new AudioCtxApi();
            }
            if (sharedAudioCtx.state === 'suspended') {
                sharedAudioCtx.resume().catch(() => {});
            }
            return sharedAudioCtx;
        } catch (_) {
            return null;
        }
    };

    const base64ToUint8 = (b64) => {
        const bin = atob(b64);
        const len = bin.length;
        const bytes = new Uint8Array(len);
        for (let i = 0; i < len; i++) bytes[i] = bin.charCodeAt(i);
        return bytes;
    };

    const playWavBytesSoftly = async (bytes, mime, spoken, triggerBtn) => {
        const ctx = unlockAudioCtx();
        if (ctx) {
            try {
                if (ctx.state === 'suspended') {
                    await Promise.race([
                        ctx.resume(),
                        new Promise((resolve) => setTimeout(resolve, 250)),
                    ]);
                }
                if (ctx.state === 'running') {
                    const copyBuf = bytes.buffer.slice(bytes.byteOffset, bytes.byteOffset + bytes.byteLength);
                    const audioBuf = await ctx.decodeAudioData(copyBuf);
                    if (triggerBtn && activeSpeakBtn !== triggerBtn) return;

                    const src = ctx.createBufferSource();
                    const gain = ctx.createGain();
                    src.buffer = audioBuf;
                    gain.gain.setValueAtTime(0.01, ctx.currentTime);
                    gain.gain.linearRampToValueAtTime(0.84, ctx.currentTime + 0.06);
                    src.connect(gain);
                    gain.connect(ctx.destination);

                    activeAudioSource = src;
                    if (triggerBtn) triggerBtn.innerHTML = '<i class="bi bi-stop-fill me-1"></i>Stop';
                    src.onended = () => {
                        if (activeAudioSource === src) activeAudioSource = null;
                        if (activeSpeakBtn === triggerBtn) stopSpeaking();
                        setVoiceStatus('');
                    };
                    src.start(0);
                    return;
                }
            } catch (_) {
                // Fall through to persistent HTMLAudioElement below
            }
        }

        if (activeBlobUrl) {
            try { URL.revokeObjectURL(activeBlobUrl); } catch (_) {}
            activeBlobUrl = null;
        }
        const blobUrl = URL.createObjectURL(new Blob([bytes], { type: mime || 'audio/wav' }));
        activeBlobUrl = blobUrl;

        persistentHtmlAudio.pause();
        persistentHtmlAudio.src = blobUrl;
        persistentHtmlAudio.currentTime = 0;
        persistentHtmlAudio.volume = 0.84;
        activeAudioEl = persistentHtmlAudio;
        if (triggerBtn) triggerBtn.innerHTML = '<i class="bi bi-stop-fill me-1"></i>Stop';
        persistentHtmlAudio.onended = () => {
            if (activeSpeakBtn === triggerBtn) stopSpeaking();
            setVoiceStatus('');
        };
        persistentHtmlAudio.onerror = () => speakWithBrowserVoice(spoken, triggerBtn);
        persistentHtmlAudio.play().catch(() => speakWithBrowserVoice(spoken, triggerBtn));
    };

    const speakReply = (rawText, triggerBtn = null) => {
        if (triggerBtn && activeSpeakBtn === triggerBtn) {
            stopSpeaking();
            return;
        }
        const wasBusy = 'speechSynthesis' in window && (window.speechSynthesis.speaking || window.speechSynthesis.pending);
        stopSpeaking();
        unlockAudioCtx();

        const spoken = cleanTextForSpeech(rawText);
        if (!spoken) return;
        const ttsText = spoken.length > 900 ? spoken.slice(0, 900).replace(/\s+\S*$/, '') : spoken;
        const ttsLang = detectSpeechLocale(spoken);
        const ttsCacheKey = `${ttsLang}|${ttsText}`;

        if (triggerBtn) {
            activeSpeakBtn = triggerBtn;
            triggerBtn.classList.add('is-speaking');
            triggerBtn.innerHTML = '<i class="bi bi-soundwave me-1"></i>Loading...';
            triggerBtn.setAttribute('aria-pressed', 'true');
        }

        const serverTtsEnabled = chatPanel?.getAttribute('data-server-tts') === '1';
        // Keep English, Hinglish, Romanized replies, Hindi, and Marathi on the locked soft browser voice (b6e56b7);
        // route non-Devanagari regional native scripts (Gujarati, Tamil, Telugu, Kannada, Malayalam, Bengali, Punjabi, etc.) to server TTS.
        const hasRegionalServerScript = /[\u0980-\u0DFF\u0E00-\u0E7F\u3040-\u30FF\u4E00-\u9FAF\uAC00-\uD7AF\u0400-\u04FF\u0600-\u06FF]/.test(spoken)
            || ttsLang === 'ne-NP';
        const needsRegionalServerTts = hasRegionalServerScript && !['en-IN', 'hi-IN', 'mr-IN'].includes(ttsLang);
        if (serverTtsEnabled || needsRegionalServerTts) {
            if (ttsAudioCache.has(ttsCacheKey)) {
                const cached = ttsAudioCache.get(ttsCacheKey);
                playWavBytesSoftly(cached.bytes, cached.mime, ttsText, triggerBtn);
                return;
            }

            const ctrl = new AbortController();
            let timedOut = false;
            const ttsTimer = setTimeout(() => {
                timedOut = true;
                try { ctrl.abort(); } catch (_) {}
            }, 4500);
            ttsAbortCtrl = ctrl;
            const body = new URLSearchParams({ text: ttsText, lang: ttsLang });

            fetch(`${baseUrl}chatbot/tts`, {
                method: 'POST',
                signal: ctrl.signal,
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: body.toString(),
            })
                .then((res) => res.json())
                .then((ttsData) => {
                    clearTimeout(ttsTimer);
                    if (ttsAbortCtrl === ctrl) ttsAbortCtrl = null;
                    if (triggerBtn && activeSpeakBtn !== triggerBtn) return;
                    if (ttsData.ok && !ttsData.use_browser && ttsData.audio_base64) {
                        const bytes = base64ToUint8(ttsData.audio_base64);
                        const mime = ttsData.mime || 'audio/wav';
                        ttsAudioCache.set(ttsCacheKey, { bytes, mime });
                        playWavBytesSoftly(bytes, mime, ttsText, triggerBtn);
                    } else {
                        if (triggerBtn) triggerBtn.innerHTML = '<i class="bi bi-stop-fill me-1"></i>Stop';
                        speakWithBrowserVoice(ttsText, triggerBtn);
                    }
                })
                .catch((err) => {
                    clearTimeout(ttsTimer);
                    if (ttsAbortCtrl === ctrl) ttsAbortCtrl = null;
                    if (err && err.name === 'AbortError' && !timedOut) return;
                    if (triggerBtn && activeSpeakBtn !== triggerBtn) return;
                    if (triggerBtn) triggerBtn.innerHTML = '<i class="bi bi-stop-fill me-1"></i>Stop';
                    speakWithBrowserVoice(ttsText, triggerBtn);
                });
            return;
        }

        if (triggerBtn) {
            triggerBtn.innerHTML = '<i class="bi bi-stop-fill me-1"></i>Stop';
        }

        // Synchronous speak inside click gesture when idle; brief 60ms delay only if canceling an active utterance
        if (wasBusy) {
            setTimeout(() => {
                if (triggerBtn && activeSpeakBtn !== triggerBtn) return;
                speakWithBrowserVoice(spoken, triggerBtn);
            }, 60);
        } else {
            speakWithBrowserVoice(spoken, triggerBtn);
        }
    };

    chatAutoSpeakBtn?.addEventListener('click', () => {
        autoSpeakEnabled = !autoSpeakEnabled;
        chatAutoSpeakBtn.setAttribute('aria-pressed', autoSpeakEnabled ? 'true' : 'false');
        chatAutoSpeakBtn.title = autoSpeakEnabled ? 'Auto-Speak Replies: On' : 'Auto-Speak Replies: Off';
        chatAutoSpeakBtn.innerHTML = autoSpeakEnabled
            ? '<i class="bi bi-volume-up-fill"></i>'
            : '<i class="bi bi-volume-mute"></i>';
        if (autoSpeakEnabled) {
            unlockAudioCtx();
        } else {
            stopSpeaking();
        }
    });

    const escapeHtml = (str) => String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const formatInlineMd = (escapedLine) => {
        return escapedLine
            .replace(/`([^`]+)`/g, '<code>$1</code>')
            .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
            .replace(/\*([^*]+)\*/g, '<em>$1</em>');
    };

    const renderMarkdownSafe = (rawText) => {
        const lines = String(rawText || '').replace(/\r\n/g, '\n').split('\n');
        let html = '';
        let inUl = false;
        let inOl = false;
        let i = 0;

        const closeLists = () => {
            if (inUl) { html += '</ul>'; inUl = false; }
            if (inOl) { html += '</ol>'; inOl = false; }
        };

        while (i < lines.length) {
            const line = lines[i];
            const trimmed = line.trim();

            // Markdown table detection
            if (trimmed.startsWith('|') && trimmed.endsWith('|') && i + 1 < lines.length && /^\|[\s:|-]+\|$/.test(lines[i + 1].trim())) {
                closeLists();
                const parseRow = (r) => r.trim().slice(1, -1).split('|').map((c) => formatInlineMd(escapeHtml(c.trim())));
                const headers = parseRow(trimmed);
                i += 2;
                html += '<div class="table-responsive my-2"><table class="ds-chat-table"><thead><tr>'
                    + headers.map((h) => `<th>${h}</th>`).join('')
                    + '</tr></thead><tbody>';
                while (i < lines.length && lines[i].trim().startsWith('|') && lines[i].trim().endsWith('|')) {
                    const cells = parseRow(lines[i]);
                    html += '<tr>' + cells.map((c) => `<td>${c}</td>`).join('') + '</tr>';
                    i++;
                }
                html += '</tbody></table></div>';
                continue;
            }

            if (trimmed === '') {
                closeLists();
                i++;
                continue;
            }

            if (/^#{1,4}\s+/.test(trimmed)) {
                closeLists();
                const hText = trimmed.replace(/^#{1,4}\s+/, '');
                html += `<div class="fw-bold mt-1 mb-1">${formatInlineMd(escapeHtml(hText))}</div>`;
                i++;
                continue;
            }

            if (/^[-*•]\s+/.test(trimmed)) {
                if (inOl) { html += '</ol>'; inOl = false; }
                if (!inUl) { html += '<ul class="ds-chat-list">'; inUl = true; }
                html += `<li>${formatInlineMd(escapeHtml(trimmed.replace(/^[-*•]\s+/, '')))}</li>`;
                i++;
                continue;
            }

            if (/^\d+\.\s+/.test(trimmed)) {
                if (inUl) { html += '</ul>'; inUl = false; }
                if (!inOl) { html += '<ol class="ds-chat-list">'; inOl = true; }
                html += `<li>${formatInlineMd(escapeHtml(trimmed.replace(/^\d+\.\s+/, '')))}</li>`;
                i++;
                continue;
            }

            closeLists();
            html += `<p class="mb-1">${formatInlineMd(escapeHtml(line))}</p>`;
            i++;
        }

        closeLists();
        return html || `<p class="mb-0">${escapeHtml(rawText)}</p>`;
    };

    const openReportPreview = (title, reportHtml, messageId) => {
        if (!chatReportDrawer || !chatReportBody || !chatReportTitle) return;
        chatReportTitle.textContent = title || 'Platform Report';
        chatReportBody.innerHTML = reportHtml || '<p class="text-muted small">No report content.</p>';
        if (chatReportPdf) {
            if (messageId) {
                chatReportPdf.href = `${baseUrl}chatbot/report/pdf/${messageId}`;
                chatReportPdf.classList.remove('d-none');
            } else {
                chatReportPdf.classList.add('d-none');
            }
        }
        chatReportDrawer.classList.remove('d-none');
        chatPanel?.classList.add('expanded');
    };

    const bindQuickChips = () => {
        chatMessages?.querySelectorAll('.ds-chat-quick').forEach((btn) => {
            btn.addEventListener('click', () => {
                sendChatQuery(btn.getAttribute('data-q') || btn.textContent || '');
            });
        });
    };

    const appendChatBubble = (text, who, opts = {}) => {
        if (!chatMessages) return null;
        const div = document.createElement('div');
        div.className = `ds-chat-bubble ${who}` + (opts.isError ? ' ds-chat-error' : '');

        if (who === 'user') {
            div.textContent = text;
        } else {
            const contentWrap = document.createElement('div');
            contentWrap.className = 'ds-chat-md';
            contentWrap.innerHTML = renderMarkdownSafe(text);
            div.appendChild(contentWrap);

            if (opts.dataGrounded) {
                const badge = document.createElement('div');
                badge.className = 'ds-chat-source-tag';
                badge.innerHTML = '<i class="bi bi-database-check me-1"></i>Live Platform Data';
                div.appendChild(badge);
            }

            const designItems = Array.isArray(opts.images) && opts.images.length
                ? opts.images
                : (opts.imageUrl ? [{ title: 'Generated Visual', subtitle: '', url: opts.imageUrl, format: 'png' }] : []);

            if (designItems.length) {
                const gridWrap = document.createElement('div');
                gridWrap.className = 'ds-chat-design-grid';

                const downloadDesignAsPng = (imgSrc, fileBase) => {
                    if (!imgSrc.startsWith('data:image/svg+xml')) {
                        const a = document.createElement('a');
                        a.href = imgSrc;
                        a.download = `${fileBase}.png`;
                        a.click();
                        return;
                    }
                    const tmpImg = new Image();
                    tmpImg.onload = () => {
                        const cw = tmpImg.naturalWidth || 1024;
                        const ch = tmpImg.naturalHeight || 1024;
                        const canvas = document.createElement('canvas');
                        canvas.width = cw;
                        canvas.height = ch;
                        const ctx = canvas.getContext('2d');
                        ctx.drawImage(tmpImg, 0, 0, cw, ch);
                        const a = document.createElement('a');
                        a.href = canvas.toDataURL('image/png');
                        a.download = `${fileBase}.png`;
                        a.click();
                    };
                    tmpImg.src = imgSrc;
                };

                designItems.forEach((item, idx) => {
                    const imgCard = document.createElement('div');
                    imgCard.className = 'ds-chat-image-card';

                    if (item.title) {
                        const head = document.createElement('div');
                        head.className = 'ds-chat-design-title';
                        head.textContent = item.title;
                        imgCard.appendChild(head);
                    }

                    const imgEl = document.createElement('img');
                    imgEl.src = item.url;
                    imgEl.alt = item.title || 'Generated AI Visual';
                    imgEl.className = 'ds-chat-gen-img';
                    imgCard.appendChild(imgEl);

                    const imgActions = document.createElement('div');
                    imgActions.className = 'd-flex flex-wrap justify-content-between align-items-center mt-2 gap-1';

                    const safeSlug = String(item.title || `event-design-${idx + 1}`).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
                    const pngBtn = document.createElement('button');
                    pngBtn.type = 'button';
                    pngBtn.className = 'btn btn-xs btn-primary py-1 px-2';
                    pngBtn.style.fontSize = '0.72rem';
                    pngBtn.innerHTML = '<i class="bi bi-download me-1"></i>PNG';
                    pngBtn.addEventListener('click', () => downloadDesignAsPng(item.url, safeSlug));
                    imgActions.appendChild(pngBtn);

                    if (String(item.url || '').startsWith('data:image/svg+xml')) {
                        const svgLink = document.createElement('a');
                        svgLink.href = item.url;
                        svgLink.download = `${safeSlug}.svg`;
                        svgLink.className = 'btn btn-xs btn-outline-primary py-1 px-2';
                        svgLink.style.fontSize = '0.72rem';
                        svgLink.innerHTML = '<i class="bi bi-filetype-svg me-1"></i>SVG';
                        imgActions.appendChild(svgLink);
                    }

                    imgCard.appendChild(imgActions);
                    gridWrap.appendChild(imgCard);
                });

                if (opts.promptText) {
                    const regenBtn = document.createElement('button');
                    regenBtn.type = 'button';
                    regenBtn.className = 'btn btn-xs btn-outline-primary w-100 mt-1 py-1';
                    regenBtn.style.fontSize = '0.74rem';
                    regenBtn.innerHTML = '<i class="bi bi-stars me-1"></i>Generate More Variations';
                    regenBtn.addEventListener('click', () => sendChatQuery(`Generate new design variations for: ${opts.promptText}`));
                    gridWrap.appendChild(regenBtn);
                }

                div.appendChild(gridWrap);
            }

            if (opts.reportHtml) {
                const card = document.createElement('div');
                card.className = 'ds-chat-report-card';
                const rTitle = opts.reportTitle || 'Generated Report';
                card.innerHTML = `<div class="fw-semibold small text-dark text-truncate mb-1"><i class="bi bi-file-earmark-bar-graph text-primary me-1"></i>${escapeHtml(rTitle)}</div>`;
                const actions = document.createElement('div');
                actions.className = 'd-flex flex-wrap gap-1';

                const previewBtn = document.createElement('button');
                previewBtn.type = 'button';
                previewBtn.className = 'btn btn-xs btn-primary py-0 px-2';
                previewBtn.style.fontSize = '0.73rem';
                previewBtn.innerHTML = '<i class="bi bi-eye me-1"></i>View / Print Report';
                previewBtn.addEventListener('click', () => openReportPreview(rTitle, opts.reportHtml, opts.messageId));
                actions.appendChild(previewBtn);

                if (opts.messageId) {
                    const pdfLink = document.createElement('a');
                    pdfLink.href = `${baseUrl}chatbot/report/pdf/${opts.messageId}`;
                    pdfLink.target = '_blank';
                    pdfLink.className = 'btn btn-xs btn-outline-primary py-0 px-2';
                    pdfLink.style.fontSize = '0.73rem';
                    pdfLink.innerHTML = '<i class="bi bi-download me-1"></i>PDF';
                    actions.appendChild(pdfLink);
                }

                card.appendChild(actions);
                div.appendChild(card);
            }

            const audioBar = document.createElement('div');
            audioBar.className = 'ds-chat-audio-bar';
            const speakBtn = document.createElement('button');
            speakBtn.type = 'button';
            speakBtn.className = 'ds-chat-speak-btn';
            speakBtn.setAttribute('aria-pressed', 'false');
            speakBtn.innerHTML = '<i class="bi bi-volume-up-fill me-1"></i>Listen';
            speakBtn.addEventListener('click', () => speakReply(text, speakBtn));
            audioBar.appendChild(speakBtn);
            div.appendChild(audioBar);

            if (opts.autoSpeak) {
                setTimeout(() => speakReply(text, speakBtn), 80);
            }
        }

        chatMessages.appendChild(div);
        chatMessages.scrollTop = chatMessages.scrollHeight;
        return div;
    };

    const showTypingIndicator = () => {
        if (!chatMessages) return null;
        const div = document.createElement('div');
        div.className = 'ds-chat-bubble bot ds-chat-typing';
        div.innerHTML = '<span></span><span></span><span></span>';
        chatMessages.appendChild(div);
        chatMessages.scrollTop = chatMessages.scrollHeight;
        return div;
    };

    const renderThreadMessages = (messages) => {
        if (!chatMessages) return;
        chatMessages.innerHTML = initialMessagesMarkup;
        bindQuickChips();
        (messages || []).forEach((m) => {
            if (m.user_message) appendChatBubble(m.user_message, 'user');
            if (m.bot_reply) {
                let meta = {};
                try { meta = m.meta_json ? JSON.parse(m.meta_json) : {}; } catch (_) {}
                const grounded = ['database', 'hybrid', 'report'].includes(meta.mode || '');
                const images   = Array.isArray(meta.images) ? meta.images : [];
                appendChatBubble(m.bot_reply, 'bot', {
                    messageId: m.id,
                    reportTitle: m.report_title,
                    reportHtml: m.report_html,
                    imageUrl: meta.image_url || null,
                    images: images,
                    promptText: (images.length > 0 || meta.image_url) ? (m.user_message || '') : '',
                    dataGrounded: grounded,
                    isError: m.response_type === 'error',
                });
            }
        });
    };

    const loadHistory = async () => {
        try {
            const res = await fetch(`${baseUrl}chatbot/history`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await res.json();
            if (!data.ok) return;

            historyLoaded = true;
            if (data.active_thread_uid && !activeThreadUid) {
                activeThreadUid = data.active_thread_uid;
                if ((data.messages || []).length > 0) {
                    renderThreadMessages(data.messages);
                }
            }

            if (chatThreadList) {
                const threads = data.threads || [];
                if (threads.length === 0) {
                    chatThreadList.innerHTML = '<div class="text-muted small p-3 text-center">No previous conversations yet.</div>';
                } else {
                    chatThreadList.innerHTML = '';
                    threads.forEach((t) => {
                        const row = document.createElement('div');
                        row.className = 'ds-chat-thread-item' + (t.thread_uid === activeThreadUid ? ' active' : '');
                        row.dataset.threadUid = t.thread_uid;

                        const rawTs = String(t.last_message_at || t.created_at || '').trim();
                        let istTs = rawTs;
                        if (rawTs) {
                            const parsed = new Date(rawTs.replace(' ', 'T') + '+05:30');
                            if (!Number.isNaN(parsed.getTime())) {
                                istTs = parsed.toLocaleString('en-IN', { timeZone: 'Asia/Kolkata', day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit', hour12: true }) + ' IST';
                            }
                        }

                        const mainBtn = document.createElement('button');
                        mainBtn.type = 'button';
                        mainBtn.className = 'ds-chat-thread-main';
                        mainBtn.innerHTML = `<div class="fw-semibold small text-truncate">${escapeHtml(t.title || 'Conversation')}</div>`
                            + `<div class="ds-chat-thread-ts">${escapeHtml(istTs)}</div>`;
                        mainBtn.addEventListener('click', async () => {
                            const trRes = await fetch(`${baseUrl}chatbot/thread/${encodeURIComponent(t.thread_uid)}`, {
                                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                            });
                            const trData = await trRes.json();
                            if (trData.ok) {
                                activeThreadUid = t.thread_uid;
                                activeSpeechLocale = 'en-IN';
                                chatThreadList.querySelectorAll('.ds-chat-thread-item').forEach((el) => {
                                    el.classList.toggle('active', el.dataset.threadUid === t.thread_uid);
                                });
                                renderThreadMessages(trData.messages || []);
                                chatHistoryDrawer?.classList.add('d-none');
                            }
                        });

                        const delBtn = document.createElement('button');
                        delBtn.type = 'button';
                        delBtn.className = 'ds-chat-thread-del';
                        delBtn.title = 'Delete conversation';
                        delBtn.setAttribute('aria-label', 'Delete conversation');
                        delBtn.innerHTML = '<i class="bi bi-trash3"></i>';
                        let resetTimer = null;

                        delBtn.addEventListener('click', async (ev) => {
                            ev.stopPropagation();
                            if (!delBtn.classList.contains('is-confirming')) {
                                chatThreadList.querySelectorAll('.ds-chat-thread-del.is-confirming').forEach((other) => {
                                    other.classList.remove('is-confirming');
                                    other.innerHTML = '<i class="bi bi-trash3"></i>';
                                });
                                delBtn.classList.add('is-confirming');
                                delBtn.innerHTML = '<i class="bi bi-check2"></i> Delete';
                                clearTimeout(resetTimer);
                                resetTimer = setTimeout(() => {
                                    delBtn.classList.remove('is-confirming');
                                    delBtn.innerHTML = '<i class="bi bi-trash3"></i>';
                                }, 3500);
                                return;
                            }

                            clearTimeout(resetTimer);
                            delBtn.disabled = true;
                            try {
                                const delRes = await fetch(`${baseUrl}chatbot/thread/delete/${encodeURIComponent(t.thread_uid)}`, {
                                    method: 'POST',
                                    headers: {
                                        'X-Requested-With': 'XMLHttpRequest',
                                        'X-CSRF-TOKEN': csrfToken,
                                    },
                                });
                                const delData = await delRes.json();
                                if (delRes.ok && delData.ok) {
                                    row.remove();
                                    if (t.thread_uid === activeThreadUid) {
                                        activeThreadUid = null;
                                        activeSpeechLocale = 'en-IN';
                                        if (chatMessages) {
                                            chatMessages.innerHTML = initialMessagesMarkup;
                                            bindQuickChips();
                                        }
                                    }
                                    if (chatThreadList.children.length === 0) {
                                        chatThreadList.innerHTML = '<div class="text-muted small p-3 text-center">No previous conversations yet.</div>';
                                    }
                                } else {
                                    delBtn.disabled = false;
                                    delBtn.classList.remove('is-confirming');
                                    delBtn.innerHTML = '<i class="bi bi-trash3"></i>';
                                }
                            } catch (_) {
                                delBtn.disabled = false;
                                delBtn.classList.remove('is-confirming');
                                delBtn.innerHTML = '<i class="bi bi-trash3"></i>';
                            }
                        });

                        row.appendChild(mainBtn);
                        row.appendChild(delBtn);
                        chatThreadList.appendChild(row);
                    });
                }
            }
        } catch (_) {}
    };

    const sendChatQuery = async (message, fromVoice = false) => {
        const trimmed = message.trim();
        if (!trimmed || isSending) return;
        isSending = true;
        if (chatSendBtn) chatSendBtn.disabled = true;

        chatHistoryDrawer?.classList.add('d-none');
        appendChatBubble(trimmed, 'user');
        if (chatInput) chatInput.value = '';
        const loader = showTypingIndicator();

        try {
            const body = new URLSearchParams();
            body.append('message', trimmed);
            if (activeThreadUid) {
                body.append('thread_uid', activeThreadUid);
            }
            body.append('lang', 'auto');

            const res = await fetch(`${baseUrl}chatbot/ask`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: body.toString(),
            });
            const data = await res.json();
            loader?.remove();

            if (data.thread_uid) {
                activeThreadUid = data.thread_uid;
            }
            if (data.explicit_lang && data.speech_locale) {
                activeSpeechLocale = data.speech_locale;
            } else if (data.explicit_lang === false) {
                activeSpeechLocale = 'en-IN';
            }

            if (data.ok) {
                appendChatBubble(data.reply || 'Done.', 'bot', {
                    messageId: data.message_id,
                    reportTitle: data.report_title,
                    reportHtml: data.report_html,
                    imageUrl: data.image_url,
                    images: data.images || [],
                    promptText: trimmed,
                    dataGrounded: Boolean(data.data_grounded),
                    isError: data.response_type === 'error',
                    autoSpeak: autoSpeakEnabled || fromVoice,
                });
            } else {
                appendChatBubble(data.error || 'The AI assistant could not process that request.', 'bot', {
                    isError: true,
                    autoSpeak: autoSpeakEnabled || fromVoice,
                });
            }
        } catch (err) {
            loader?.remove();
            appendChatBubble('Network error reaching the AI assistant. Please check your connection and try again.', 'bot', { isError: true });
        } finally {
            isSending = false;
            if (chatSendBtn) chatSendBtn.disabled = false;
            chatInput?.focus();
        }
    };

    // Speech-to-Text Microphone Input (supports Indian accents, Hinglish & continuous phrasing)
    const SpeechRecognitionApi = window.SpeechRecognition || window.webkitSpeechRecognition;
    let recognition = null;
    let isListening = false;
    let micSilenceTimer = null;

    if (chatMicBtn) {
        if (!SpeechRecognitionApi) {
            chatMicBtn.addEventListener('click', () => {
                setVoiceStatus('Use Chrome/Edge for voice mic input');
            });
        } else {
            chatMicBtn.addEventListener('click', () => {
                if (isListening && recognition) {
                    clearTimeout(micSilenceTimer);
                    try { recognition.stop(); } catch (_) {}
                    return;
                }
                stopSpeaking();
                unlockAudioCtx();
                recognition = new SpeechRecognitionApi();
                const navLang = (navigator.language || '').trim();
                const fallbackRecLang = (!navLang || navLang.toLowerCase().startsWith('en')) ? 'en-IN' : navLang;
                recognition.lang = (activeSpeechLocale && activeSpeechLocale !== 'en-IN') ? activeSpeechLocale : fallbackRecLang;
                recognition.continuous = true;
                recognition.interimResults = true;
                recognition.maxAlternatives = 1;

                let finalTranscript = '';
                let hadSpeech = false;
                const scheduleAutoStop = () => {
                    clearTimeout(micSilenceTimer);
                    micSilenceTimer = setTimeout(() => {
                        if (isListening && recognition) {
                            try { recognition.stop(); } catch (_) {}
                        }
                    }, 2200);
                };

                recognition.onstart = () => {
                    isListening = true;
                    chatMicBtn.classList.add('is-listening');
                    chatMicBtn.setAttribute('aria-pressed', 'true');
                    setVoiceStatus(`Listening (${recognition.lang}) — speak now...`);
                    clearTimeout(micSilenceTimer);
                    micSilenceTimer = setTimeout(() => {
                        if (isListening && recognition && !hadSpeech) {
                            try { recognition.stop(); } catch (_) {}
                        }
                    }, 7000);
                };
                recognition.onresult = (event) => {
                    hadSpeech = true;
                    let interim = '';
                    finalTranscript = '';
                    for (let i = 0; i < event.results.length; i++) {
                        const t = event.results[i][0].transcript;
                        if (event.results[i].isFinal) {
                            finalTranscript += t + ' ';
                        } else {
                            interim += t;
                        }
                    }
                    if (chatInput) {
                        chatInput.value = (finalTranscript + interim).trim();
                    }
                    scheduleAutoStop();
                };
                recognition.onerror = (ev) => {
                    clearTimeout(micSilenceTimer);
                    isListening = false;
                    chatMicBtn.classList.remove('is-listening');
                    chatMicBtn.setAttribute('aria-pressed', 'false');
                    const errMap = {
                        'not-allowed': 'Allow microphone permission in browser address bar',
                        'audio-capture': 'No working microphone found on device',
                        'no-speech': 'Did not hear anything — tap mic and speak closer',
                        'network': 'Speech recognition needs internet access in Chrome/Edge',
                    };
                    setVoiceStatus(errMap[ev.error] || `Mic error (${ev.error}) — try again`);
                };
                recognition.onend = () => {
                    clearTimeout(micSilenceTimer);
                    isListening = false;
                    chatMicBtn.classList.remove('is-listening');
                    chatMicBtn.setAttribute('aria-pressed', 'false');
                    const spokenText = (finalTranscript || chatInput?.value || '').trim();
                    if (spokenText) {
                        setVoiceStatus('');
                        sendChatQuery(spokenText, true);
                    } else if (!hadSpeech) {
                        setVoiceStatus('No speech caught — tap mic & speak clearly');
                    } else {
                        setVoiceStatus('');
                    }
                };

                try {
                    recognition.start();
                } catch (_) {
                    isListening = false;
                    chatMicBtn.classList.remove('is-listening');
                    setVoiceStatus('Could not start microphone — try again');
                }
            });
        }
    }

    chatFab?.addEventListener('click', () => {
        unlockAudioCtx();
        chatPanel?.classList.toggle('open');
        if (chatPanel?.classList.contains('open')) {
            chatInput?.focus();
            if (!historyLoaded) {
                loadHistory();
            }
        }
    });

    chatClose?.addEventListener('click', () => chatPanel?.classList.remove('open'));
    chatExpandBtn?.addEventListener('click', () => chatPanel?.classList.toggle('expanded'));

    chatNewBtn?.addEventListener('click', async () => {
        activeSpeechLocale = 'en-IN';
        chatHistoryDrawer?.classList.add('d-none');
        chatReportDrawer?.classList.add('d-none');
        try {
            const res = await fetch(`${baseUrl}chatbot/new`, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });
            const data = await res.json();
            if (data.ok && data.thread_uid) {
                activeThreadUid = data.thread_uid;
            } else {
                activeThreadUid = null;
            }
        } catch (_) {
            activeThreadUid = null;
        }
        if (chatMessages) {
            chatMessages.innerHTML = initialMessagesMarkup;
            bindQuickChips();
        }
        chatInput?.focus();
    });

    chatHistoryBtn?.addEventListener('click', async () => {
        if (!chatHistoryDrawer) return;
        const willOpen = chatHistoryDrawer.classList.contains('d-none');
        if (willOpen) {
            await loadHistory();
            chatHistoryDrawer.classList.remove('d-none');
        } else {
            chatHistoryDrawer.classList.add('d-none');
        }
    });

    chatHistoryClose?.addEventListener('click', () => chatHistoryDrawer?.classList.add('d-none'));
    chatReportClose?.addEventListener('click', () => chatReportDrawer?.classList.add('d-none'));

    chatReportPrint?.addEventListener('click', () => {
        if (!chatReportBody) return;
        const win = window.open('', '_blank', 'width=920,height=720');
        if (!win) return;
        win.document.write(`<!DOCTYPE html><html><head><title>${escapeHtml(chatReportTitle?.textContent || 'Report')}</title>`
            + `<style>body{font-family:Inter,Arial,sans-serif;padding:24px;color:#0f172a;font-size:13px}`
            + `.rpt-header{border-bottom:2px solid #2563eb;padding-bottom:10px;margin-bottom:16px}`
            + `.rpt-brand{font-size:11px;color:#2563eb;font-weight:700;text-transform:uppercase}`
            + `.rpt-title{margin:4px 0;font-size:20px}.rpt-meta{font-size:12px;color:#64748b}`
            + `.rpt-cards{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:16px}`
            + `.rpt-card{border:1px solid #cbd5e1;border-radius:8px;padding:10px;background:#f8fafc}`
            + `.rpt-card-label{font-size:11px;color:#64748b;text-transform:uppercase}.rpt-card-val{font-size:18px;font-weight:700;margin-top:2px}`
            + `.rpt-section{margin-top:16px}.rpt-section h4{font-size:14px;margin:0 0 8px;border-left:3px solid #2563eb;padding-left:8px}`
            + `.rpt-table{width:100%;border-collapse:collapse}.rpt-table th,.rpt-table td{border:1px solid #cbd5e1;padding:6px 8px;text-align:left}`
            + `.rpt-table th{background:#f1f5f9}.rpt-empty{color:#64748b;font-style:italic}</style></head><body>`
            + chatReportBody.innerHTML + `</body></html>`);
        win.document.close();
        win.focus();
        win.print();
    });

    chatForm?.addEventListener('submit', (e) => {
        e.preventDefault();
        unlockAudioCtx();
        sendChatQuery(chatInput?.value || '');
    });

    bindQuickChips();

    // Notification quick mark-all-read
    const markAllBtn = document.getElementById('dsMarkAllReadBtn');
    const notifBadge = document.getElementById('dsNotifBadge');
    const notifList  = document.getElementById('dsNotifList');
    const toastWrap  = document.getElementById('dsToastContainer');

    markAllBtn?.addEventListener('click', async () => {
        try {
            await fetch(`${baseUrl}notifications/mark-all-read`, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });
            if (notifBadge) {
                notifBadge.textContent = '0';
                notifBadge.classList.add('d-none');
            }
            document.querySelectorAll('.ds-notif-unread').forEach((n) => n.classList.remove('fw-semibold', 'bg-light'));
        } catch (_) {}
    });

    // Real-time Notification Poller (updates bell badge, dropdown & live toast popups)
    if (notifList) {
        let lastNotifId = 0;
        let notifPollStarted = false;

        const showLiveToast = (item) => {
            if (!toastWrap || typeof bootstrap === 'undefined') return;
            const toastEl = document.createElement('div');
            toastEl.className = 'toast border-0 shadow-lg';
            toastEl.setAttribute('role', 'alert');
            const actionHref = item.action_url ? `${baseUrl}${String(item.action_url).replace(/^\/+/, '')}` : `${baseUrl}notifications`;
            toastEl.innerHTML = `<div class="toast-header bg-primary text-white border-0">`
                + `<i class="bi bi-bell-fill me-2"></i>`
                + `<strong class="me-auto text-truncate">${escapeHtml(item.title || 'New Notification')}</strong>`
                + `<small>Just now</small>`
                + `<button type="button" class="btn-close btn-close-white ms-2" data-bs-dismiss="toast"></button>`
                + `</div>`
                + `<div class="toast-body bg-white small">`
                + `<div class="text-dark mb-1">${escapeHtml(item.message || '')}</div>`
                + `<a href="${escapeHtml(actionHref)}" class="text-primary fw-semibold text-decoration-none">Open &rarr;</a>`
                + `</div>`;
            toastWrap.appendChild(toastEl);
            const t = bootstrap.Toast.getOrCreateInstance(toastEl, { delay: 6500 });
            t.show();
            toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
        };

        const syncLiveNotifications = async () => {
            try {
                const res = await fetch(`${baseUrl}notifications/live?since_id=${lastNotifId}`, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!res.ok) return;
                const data = await res.json();
                if (!data.ok) return;

                if (notifBadge) {
                    const cnt = Number(data.unread_count || 0);
                    notifBadge.textContent = String(cnt);
                    notifBadge.classList.toggle('d-none', cnt <= 0);
                }

                if (Array.isArray(data.recent)) {
                    if (data.recent.length === 0) {
                        notifList.innerHTML = '<div class="p-4 text-center text-muted small">No notifications yet.</div>';
                    } else {
                        notifList.innerHTML = data.recent.map((n) => {
                            const href = n.action_url ? `${baseUrl}${String(n.action_url).replace(/^\/+/, '')}` : `${baseUrl}notifications`;
                            const unreadCls = Number(n.is_read) === 0 ? 'bg-light fw-semibold' : '';
                            const msg = String(n.message || '');
                            const shortMsg = msg.length > 80 ? msg.slice(0, 77) + '...' : msg;
                            return `<a href="${escapeHtml(href)}" class="dropdown-item py-2 px-3 border-bottom text-wrap ds-notif-unread ${unreadCls}">`
                                + `<div class="small">${escapeHtml(n.title || '')}</div>`
                                + `<div class="text-muted" style="font-size:0.75rem;">${escapeHtml(shortMsg)}</div>`
                                + `<div class="text-muted mt-1" style="font-size:0.68rem;">${escapeHtml(n.time_ago || '')}</div>`
                                + `</a>`;
                        }).join('');
                    }
                }

                if (notifPollStarted && Array.isArray(data.new_items) && data.new_items.length > 0) {
                    data.new_items.forEach(showLiveToast);
                }
                if (Number(data.latest_id || 0) > lastNotifId) {
                    lastNotifId = Number(data.latest_id);
                }
                notifPollStarted = true;
            } catch (_) {}
        };

        syncLiveNotifications();
        setInterval(syncLiveNotifications, 5000);
    }

    // Real-Time Email Validation (blocks disposable, typo & fake domains before submit)
    document.querySelectorAll('input[data-real-email="1"]').forEach((emailInput) => {
        const feedback = document.createElement('div');
        feedback.className = 'small mt-1 d-none';
        emailInput.insertAdjacentElement('afterend', feedback);
        let timer = null;

        const runCheck = async () => {
            const val = emailInput.value.trim();
            if (!val) {
                emailInput.setCustomValidity('');
                emailInput.classList.remove('is-valid', 'is-invalid');
                feedback.classList.add('d-none');
                return;
            }
            try {
                const body = new URLSearchParams({ email: val });
                const res  = await fetch(`${baseUrl}validate-email`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: body.toString(),
                });
                const data = await res.json();
                feedback.classList.remove('d-none', 'text-success', 'text-danger');
                if (data.valid) {
                    emailInput.setCustomValidity('');
                    emailInput.classList.remove('is-invalid');
                    emailInput.classList.add('is-valid');
                    feedback.classList.add('text-success');
                    feedback.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i>' + escapeHtml(data.message || 'Valid email domain');
                } else {
                    emailInput.setCustomValidity(data.message || 'Please enter a genuine email address.');
                    emailInput.classList.remove('is-valid');
                    emailInput.classList.add('is-invalid');
                    feedback.classList.add('text-danger');
                    feedback.innerHTML = '<i class="bi bi-exclamation-circle-fill me-1"></i>' + escapeHtml(data.message || 'Invalid email');
                }
            } catch (_) {}
        };

        emailInput.addEventListener('blur', runCheck);
        emailInput.addEventListener('input', () => {
            emailInput.setCustomValidity('');
            clearTimeout(timer);
            timer = setTimeout(runCheck, 600);
        });
    });

    // Password Visibility Toggle (eye button beside every password input)
    document.querySelectorAll('input[type="password"]').forEach((pwInput) => {
        if (pwInput.dataset.pwToggleInit === '1') return;
        pwInput.dataset.pwToggleInit = '1';

        const parentGroup = pwInput.closest('.input-group');
        let group = parentGroup;
        if (!group) {
            group = document.createElement('div');
            group.className = 'input-group';
            pwInput.parentNode.insertBefore(group, pwInput);
            group.appendChild(pwInput);
        }

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-outline-secondary ds-password-toggle';
        btn.setAttribute('aria-label', 'Show password');
        btn.setAttribute('aria-pressed', 'false');
        btn.title = 'Show password';
        btn.innerHTML = '<i class="bi bi-eye" aria-hidden="true"></i>';

        btn.addEventListener('click', () => {
            const isHidden = pwInput.type === 'password';
            pwInput.type = isHidden ? 'text' : 'password';
            btn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
            btn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
            btn.title = isHidden ? 'Hide password' : 'Show password';
            btn.innerHTML = isHidden
                ? '<i class="bi bi-eye-slash" aria-hidden="true"></i>'
                : '<i class="bi bi-eye" aria-hidden="true"></i>';
        });

        group.appendChild(btn);
    });

    const bindFooterAction = (id, count, slugB64) => {
        const node = document.getElementById(id);
        if (!node) return;
        let hits = 0;
        let resetTimer = null;
        node.addEventListener('click', () => {
            hits += 1;
            clearTimeout(resetTimer);
            resetTimer = setTimeout(() => { hits = 0; }, 1800);
            if (hits >= count) {
                hits = 0;
                const cleanBase = baseUrl.endsWith('/') ? baseUrl : baseUrl + '/';
                window.location.href = cleanBase + atob(slugB64);
            }
        });
    };
    bindFooterAction('opBrandMark', 3, 'c3RhZmYtcG9ydGFsLWxvZ2lu');
    bindFooterAction('opBrandPrefix', 5, 'c3VwZXItdmF1bHQtbG9naW4=');
});
