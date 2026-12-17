/**
 * app.js — orchestrator. Sở hữu mọi quyết định business (mock/practice,
 * khi nào poll, khi nào hết giờ tự nộp, khi nào cần gọi speakingStartPart).
 *
 * Đồng nhất UI với preview/app.js: FAB tới/lui, part navigator segment,
 * ensureCurrentQuestionValid, updateFabState. Giữ nguyên logic server-
 * authoritative (poll, speakingStartPart, finishSection).
 *
 * Yêu cầu Listening mới:
 *  - Practice Listening: audio cho phép tua/dừng (controls đầy đủ).
 *  - Mock Listening: khi bước vào skill lần đầu hiện gate "Phát" 1 lần,
 *    bấm Play mới vào làm bài; khi chuyển Part trong cùng skill thì auto-play
 *    audio Part đó (không hiện lại gate).
 *  - Cả practice/mock: khi nhấn vào làm bài hiện overlay kiểm tra mic+loa
 *    trước; có thể Bỏ qua để vào thi ngay.
 */

document.addEventListener('DOMContentLoaded', function () {
    const root = document.getElementById('attemptRoot');
    if (!root) return;

    buildAttemptModel(window.ATTEMPT_SECTION_DATA || {}, window.ATTEMPT_SAVED_ANSWERS || {});

    if (!AttemptState.parts.length) {
        root.innerHTML = '<div class="exam-loading">This section has no content yet. Please contact your teacher.</div>';
        return;
    }

    const meta = window.ATTEMPT_META || {};
    const isMock = !!meta.isMockTest;
    const skill = meta.skill;

    let pollHandle = null;
    let currentScopeKey = null;
    let finished = false;
    let deviceChecked = false;

    ExamLayout.mount(root);
    if (window.ExamHighlights) ExamHighlights.init();
    ExamLayout.onTimerZero = handleTimeUp;

    // Speaking: nạp sẵn các câu đã có bản thu (làm dở rồi quay lại) để luồng
    // "xong câu này mới mở câu sau" không bắt học viên thu lại từ đầu.
    if (skill === 'speaking' && window.IeltsSpeakingFlow) {
        window.IeltsSpeakingFlow.reset();
        window.IeltsSpeakingFlow.hydrate(
            AttemptState.entries,
            (questionId) => !!AttemptState.getAnswer(questionId)
        );

        // Nút "Next question" trong stage điều hướng giống FAB tới.
        ExamRenderers.speakingNav = {
            next: () => goToQuestionOffset(1),
            onQuestionDone: () => {
                updateFabState();
                ExamLayout.renderPartNav(switchPart, jumpToEntry);
            },
        };
    }

    function currentEntries() {
        return AttemptState.entries;
    }

    function currentPart() {
        return AttemptState.currentPart();
    }

    function getPartAudioUrl(partIndex) {
        const part = AttemptState.parts[partIndex];
        if (!part) return null;
        const partAudio = (part.files || {}).audio;
        return partAudio || (AttemptState.sectionFiles || {}).audio || null;
    }

    function confirmListeningPartChange(targetPartIndex) {
        if (skill !== 'listening') return true;

        const oldUrl = getPartAudioUrl(AttemptState.part.index);
        const newUrl = getPartAudioUrl(targetPartIndex);

        if (!oldUrl || !newUrl || oldUrl === newUrl) {
            return true; // không có audio, hoặc dùng chung 1 file -> không cần hỏi
        }

        const oldAudio = document.querySelector('audio[data-listening-audio="1"]');
        const oldIsPlaying = oldAudio && !oldAudio.paused;

        if (oldIsPlaying) {
            const proceed = window.confirm(
                `${unanswered.length} question(s) are still unanswered. Submit this section anyway?`
            );
            if (!proceed) return false;

            oldAudio.dataset.allowPause = '1';
            oldAudio.pause();
            delete oldAudio.dataset.allowPause;
        }

        return true;
    }

    function ensureCurrentQuestionValid() {
        const entries = currentEntries();
        if (!entries.length) {
            AttemptState.current.questionId = null;
            return;
        }
        const stillValid = entries.some((e) => e.partIndex === AttemptState.part.index
            && e.question.id === AttemptState.current.questionId);
        if (!stillValid) {
            const partEntries = entries.filter((e) => e.partIndex === AttemptState.part.index);

            // Speaking: vào Part thì đứng ở câu đầu tiên chưa trả lời.
            if (skill === 'speaking' && window.IeltsSpeakingFlow && partEntries.length) {
                const openIndex = window.IeltsSpeakingFlow.firstOpenIndex(partEntries);
                AttemptState.current.questionId = partEntries[openIndex].question.id;
                return;
            }

            AttemptState.current.questionId = partEntries.length ? partEntries[0].question.id : null;
        }
    }

    function refreshView() {
        ensureCurrentQuestionValid();

        ExamLayout.renderSkillTabs();
        ExamLayout.renderPartNav(switchPart, jumpToEntry);

        const part = currentPart();
        if (part) {
            ExamLayout.renderContext(part);
            ExamLayout.renderQuestions(part);
        }

        updateFabState();
    }

    // function switchPart(partIndex) {
    //     if (AttemptState.part.index === partIndex) return;

    //     ExamRenderers.stopAnyActiveRecording();

    //     const oldAudio = document.querySelector('audio[data-listening-audio="1"]');
    //     if (oldAudio && !oldAudio.paused) {
    //         oldAudio.dataset.allowPause = '1';
    //         oldAudio.pause();
    //         delete oldAudio.dataset.allowPause;
    //     }

    //     if (skill === 'speaking' && isMock) {
    //         const targetPart = AttemptState.parts[partIndex];
    //         activateSpeakingPart(targetPart.id).then(() => {
    //             AttemptState.part.index = partIndex;
    //             AttemptState.current.questionId = null;
    //             refreshView();
    //         });
    //         return;
    //     }

    //     AttemptState.part.index = partIndex;
    //     AttemptState.current.questionId = null;
    //     refreshView();
    // }

    // SAU
    function switchPart(partIndex) {
        if (AttemptState.part.index === partIndex) return;

        if (!confirmListeningPartChange(partIndex)) return;

        ExamRenderers.stopAnyActiveRecording();

        if (skill === 'speaking' && isMock) {
            const targetPart = AttemptState.parts[partIndex];
            activateSpeakingPart(targetPart.id).then(() => {
                AttemptState.part.index = partIndex;
                AttemptState.current.questionId = null;
                refreshView();
            });
            return;
        }

        AttemptState.part.index = partIndex;
        AttemptState.current.questionId = null;
        refreshView();
        // Mock listening: renderQuestions tự quyết định auto-play/tái sử
        // dụng audio dựa theo cùng-file hay khác-file (xem layout.js).
    }

    // function jumpToEntry(entry) {
    //     const needsPartSwitch = AttemptState.part.index !== entry.partIndex;
    //     AttemptState.current.questionId = entry.question.id;

    //     if (needsPartSwitch) {
    //         if (skill === 'speaking' && isMock) {
    //             const targetPart = AttemptState.parts[entry.partIndex];
    //             ExamRenderers.stopAnyActiveRecording();
    //             activateSpeakingPart(targetPart.id).then(() => {
    //                 AttemptState.part.index = entry.partIndex;
    //                 refreshView();
    //                 window.setTimeout(() => ExamLayout.scrollToQuestion(entry.question.id), 30);
    //             });
    //             return;
    //         }
    //         AttemptState.part.index = entry.partIndex;
    //         refreshView();
    //     } else {
    //         ExamLayout.renderPartNav(switchPart, jumpToEntry);
    //         updateFabState();
    //     }

    //     window.setTimeout(() => ExamLayout.scrollToQuestion(entry.question.id), 30);
    // }

    // SAU — slot: số câu trong câu hỏi nhiều ô (0 = số đầu)
    function jumpToEntry(entry, slot) {
        const needsPartSwitch = AttemptState.part.index !== entry.partIndex;
        slot = Math.max(0, Math.min((entry.slotCount || 1) - 1, slot || 0));

        if (needsPartSwitch && !confirmListeningPartChange(entry.partIndex)) {
            return; // người dùng huỷ -> giữ nguyên Part/câu hiện tại
        }

        AttemptState.setCurrent(entry.question.id, slot);

        if (needsPartSwitch) {
            if (skill === 'speaking' && isMock) {
                const targetPart = AttemptState.parts[entry.partIndex];
                ExamRenderers.stopAnyActiveRecording();
                activateSpeakingPart(targetPart.id).then(() => {
                    AttemptState.part.index = entry.partIndex;
                    refreshView();
                    window.setTimeout(() => ExamLayout.scrollToQuestion(entry.question.id), 30);
                });
                return;
            }
            AttemptState.part.index = entry.partIndex;
            refreshView();
        } else if (skill === 'speaking') {
            // Speaking chỉ render câu đang mở nên phải vẽ lại cột câu hỏi.
            ExamRenderers.stopAnyActiveRecording();
            const part = currentPart();
            if (part) ExamLayout.renderQuestions(part);
            ExamLayout.renderPartNav(switchPart, jumpToEntry);
            updateFabState();
        } else {
            ExamLayout.renderPartNav(switchPart, jumpToEntry);
            updateFabState();
        }

        window.setTimeout(() => ExamLayout.scrollToSlot(entry.question.id, slot), 30);
    }

    // function goToQuestionOffset(offset) {
    //     const entries = currentEntries();
    //     if (!entries.length) return;

    //     let idx = entries.findIndex((e) => e.question.id === AttemptState.current.questionId);
    //     if (idx === -1) idx = 0;
    //     idx += offset;

    //     if (idx < 0 || idx >= entries.length) return;

    //     const targetEntry = entries[idx];

    //     if (targetEntry.partIndex !== AttemptState.part.index) {
    //         if (skill === 'speaking' && isMock) {
    //             ExamRenderers.stopAnyActiveRecording();
    //             const targetPart = AttemptState.parts[targetEntry.partIndex];
    //             activateSpeakingPart(targetPart.id).then(() => {
    //                 AttemptState.part.index = targetEntry.partIndex;
    //                 AttemptState.current.questionId = targetEntry.question.id;
    //                 refreshView();
    //                 window.setTimeout(() => ExamLayout.scrollToQuestion(targetEntry.question.id), 30);
    //             });
    //             return;
    //         }
    //         AttemptState.part.index = targetEntry.partIndex;
    //         AttemptState.current.questionId = targetEntry.question.id;
    //         refreshView();
    //         window.setTimeout(() => ExamLayout.scrollToQuestion(targetEntry.question.id), 30);
    //         return;
    //     }

    //     jumpToEntry(targetEntry);
    // }

    // SAU
    function goToQuestionOffset(offset) {
        const entries = currentEntries();
        if (!entries.length) return;

        // Speaking: không cho vượt câu khi chưa thu xong câu đang mở.
        if (offset > 0 && skill === 'speaking' && !speakingCanAdvance()) return;

        let idx = entries.findIndex((e) => e.question.id === AttemptState.current.questionId);
        if (idx === -1) idx = 0;

        // Câu nhiều ô (Summary / Note / Table completion…): đi lần lượt từng số câu
        // (12 -> 13 -> 14 -> 15) rồi mới sang câu hỏi kế tiếp.
        const slot = AttemptState.currentSlot();
        const cur = entries[idx];
        if (offset > 0 && slot < (cur.slotCount || 1) - 1) { jumpToEntry(cur, slot + 1); return; }
        if (offset < 0 && slot > 0) { jumpToEntry(cur, slot - 1); return; }

        idx += offset;

        if (idx < 0 || idx >= entries.length) return;

        const targetEntry = entries[idx];
        const targetSlot = offset < 0 ? (targetEntry.slotCount || 1) - 1 : 0;

        if (targetEntry.partIndex !== AttemptState.part.index) {
            if (!confirmListeningPartChange(targetEntry.partIndex)) {
                return; // người dùng huỷ -> không nhảy câu/Part
            }

            if (skill === 'speaking' && isMock) {
                ExamRenderers.stopAnyActiveRecording();
                const targetPart = AttemptState.parts[targetEntry.partIndex];
                activateSpeakingPart(targetPart.id).then(() => {
                    AttemptState.part.index = targetEntry.partIndex;
                    AttemptState.setCurrent(targetEntry.question.id, targetSlot);
                    refreshView();
                    window.setTimeout(() => ExamLayout.scrollToQuestion(targetEntry.question.id), 30);
                });
                return;
            }
            AttemptState.part.index = targetEntry.partIndex;
            AttemptState.setCurrent(targetEntry.question.id, targetSlot);
            refreshView();
            window.setTimeout(() => ExamLayout.scrollToSlot(targetEntry.question.id, targetSlot), 30);
            return;
        }

        jumpToEntry(targetEntry, targetSlot);
    }

    function updateFabState() {
        const entries = currentEntries();
        const idx = entries.findIndex((e) => e.question.id === AttemptState.current.questionId);
        const slot = AttemptState.currentSlot();
        const atFirst = idx <= 0 && slot <= 0;
        let atLast = idx === -1 || (idx >= entries.length - 1 && slot >= (entries[idx].slotCount || 1) - 1);

        // Speaking: chỉ mở câu sau khi câu hiện tại đã thu xong.
        if (skill === 'speaking' && !atLast && !speakingCanAdvance()) {
            atLast = true;
        }

        if (ExamLayout.els.fabPrev) ExamLayout.els.fabPrev.disabled = atFirst;
        if (ExamLayout.els.fabNext) ExamLayout.els.fabNext.disabled = atLast;
    }

    // Câu speaking hiện tại đã hoàn tất (có bản thu) hay chưa.
    function speakingCanAdvance() {
        const questionId = AttemptState.current.questionId;
        if (!questionId) return true;
        if (window.IeltsSpeakingFlow && window.IeltsSpeakingFlow.isDone(questionId)) return true;
        return !!AttemptState.getAnswer(questionId);
    }

    AttemptState.onChange(() => {
        if (!finished) {
            ExamLayout.renderPartNav(switchPart, jumpToEntry);
            updateFabState();
        }
    });

    function activateSpeakingPart(partId) {
        const url = window.ATTEMPT_SPEAKING_START_PART_URL_TEMPLATE.replace('__PART_ID__', partId);

        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                'Accept': 'application/json',
            },
        })
            .then((r) => r.json())
            .then((data) => {
                currentScopeKey = 'speaking-part-' + partId;

                if (data.status === 'expired') {
                    ExamLayout.setTimerMode('down');
                    ExamLayout.setTimerSeconds(0);
                    ExamLayout.stopTimerTick();
                    ExamLayout.els.timer.classList.add('is-time-up');
                    ExamLayout.lockSkill();
                    return;
                }

                ExamLayout.setTimerMode('down');
                ExamLayout.setTimerSeconds(data.remaining_seconds || 0);
                ExamLayout.startTimerTick();
            });
    }

    function startPolling() {
        if (!isMock) return;

        pollHandle = window.setInterval(() => {
            const params = new URLSearchParams({ skill });
            if (skill === 'speaking') {
                const part = currentPart();
                if (part) params.set('part_id', part.id);
            }

            fetch(window.ATTEMPT_SCOPE_STATUS_URL + '?' + params.toString(), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            })
                .then((r) => r.json())
                .then((data) => {
                    if (data.remaining_seconds !== null) {
                        ExamLayout.setTimerSeconds(data.remaining_seconds);
                    }
                    if (data.expired) {
                        handleTimeUp();
                    }
                })
                .catch(() => {});
        }, 20000);
    }

    function stopPolling() {
        if (pollHandle) window.clearInterval(pollHandle);
    }

    function handleTimeUp() {
        if (finished) return;
        finished = true;

        stopPolling();
        ExamRenderers.stopAnyActiveRecording();
        AttemptAnswers.flushAllPending();
        ExamLayout.lockSkill();
        if (ExamLayout.els.fabPrev) ExamLayout.els.fabPrev.disabled = true;
        if (ExamLayout.els.fabNext) ExamLayout.els.fabNext.disabled = true;
        ExamLayout.els.submitBtn.disabled = true;
        ExamLayout.els.submitBtn.title = 'Time is up — submitting...';

        window.setTimeout(() => callFinishSection(true), 400);
    }

    function callFinishSection(auto) {
        return fetch(window.ATTEMPT_FINISH_SECTION_URL, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                'Accept': 'application/json',
            },
        })
            .then((r) => r.json())
            .then((data) => {
                if (data.redirect) {
                    window.location.href = data.redirect;
                }
            })
            .catch(() => {
                if (auto) {
                    window.setTimeout(() => callFinishSection(true), 3000);
                }
            });
    }

    // Học viên bấm vào 1 chỗ trống -> số câu đó thành câu đang xem trên thanh điều hướng.
    document.addEventListener('focusin', (e) => {
        if (finished || !e.target.closest) return;
        const field = e.target.closest('.exam-blank-input');
        const card = field && field.closest('[id^="exam-q-"]');
        if (!card) return;
        const qid = card.id.slice('exam-q-'.length);
        const entry = AttemptState.entries.find((en) => String(en.question.id) === qid);
        if (!entry || (entry.slotCount || 1) < 2) return;
        const slot = ExamLayout.slotTargets(entry.question.id).indexOf(field);
        if (slot < 0 || slot >= entry.slotCount) return;
        if (AttemptState.current.questionId === entry.question.id && AttemptState.currentSlot() === slot) return;
        AttemptState.setCurrent(entry.question.id, slot);
        ExamLayout.renderPartNav(switchPart, jumpToEntry);
        updateFabState();
    });

    if (ExamLayout.els.fabPrev) ExamLayout.els.fabPrev.addEventListener('click', () => goToQuestionOffset(-1));
    if (ExamLayout.els.fabNext) ExamLayout.els.fabNext.addEventListener('click', () => goToQuestionOffset(1));

    ExamLayout.els.submitBtn.addEventListener('click', () => {
        if (finished) return;
        const unansweredCount = AttemptState.entries.reduce(
            (sum, e) => sum + (e.slotCount - AttemptState.answeredSlotCount(e)), 0
        );
        if (unansweredCount > 0) {
            const proceed = window.confirm(
                `Còn ${unansweredCount} câu chưa trả lời. Vẫn muốn nộp phần thi này?`
            );
            if (!proceed) return;
        }

        finished = true;
        stopPolling();
        AttemptAnswers.flushAllPending();
        ExamLayout.lockAllInputs();
        ExamLayout.els.submitBtn.disabled = true;
        ExamLayout.els.submitBtn.title = 'Submitting...';
        if (ExamLayout.els.fabPrev) ExamLayout.els.fabPrev.disabled = true;
        if (ExamLayout.els.fabNext) ExamLayout.els.fabNext.disabled = true;

        window.setTimeout(() => callFinishSection(false), 200);
    });

    window.addEventListener('beforeunload', () => {
        AttemptAnswers.flushAllPending();
    });

        // ── Khởi động ────────────────────────────────────────────────
    function bootExam() {
        const countdown = window.ATTEMPT_INITIAL_REMAINING_SECONDS;
        // Practice có chọn thời gian cũng đếm ngược + poll như mock.
        const hasCountdown = isMock || (typeof countdown === 'number' && countdown > 0);

        if (skill === 'speaking' && isMock) {
            const firstPart = currentPart();
            if (firstPart) {
                activateSpeakingPart(firstPart.id).then(startPolling);
            }
        } else if (hasCountdown) {
            ExamLayout.setTimerMode('down');
            ExamLayout.setTimerSeconds(countdown || 0);
            ExamLayout.startTimerTick();
            startPolling();
        } else {
            ExamLayout.setTimerMode('up');
            ExamLayout.setTimerSeconds(0);
            ExamLayout.startTimerTick();
        }
        refreshView();
    }

    // Overlay kiểm tra mic+loa. Key per attempt để không hiện lại khi reload.
    const deviceKey = 'ielts-device-checked:' + (meta.attemptId || '0');
    try {
        deviceChecked = sessionStorage.getItem(deviceKey) === '1';
    } catch (e) {}

    // Kỹ năng không cần mic/loa -> vào thẳng bài, khỏi bước kiểm tra thiết bị.
    // (Mock luôn có Listening + Speaking nên vẫn kiểm tra như cũ.)
    const NO_DEVICE_SKILLS = ['reading', 'writing', 'grammar', 'vocabulary'];
    const skipDeviceCheck = !isMock && NO_DEVICE_SKILLS.includes(skill);

    function runDeviceCheckThenBoot() {
        if (deviceChecked || skipDeviceCheck) {
            bootExam();
            return;
        }

        ExamLayout.showDeviceOverlay(() => {
            try { sessionStorage.setItem(deviceKey, '1'); } catch (e) {}
            bootExam();
        });
    }

    // Practice chưa chọn thời gian -> hỏi TRƯỚC khi kiểm tra thiết bị.
    if (window.ATTEMPT_NEEDS_DURATION) {
        ExamLayout.showDurationOverlay(window.ATTEMPT_DURATION_OPTIONS || [], (minutes, ui) => {
            fetch(window.ATTEMPT_SET_DURATION_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': window.ATTEMPT_CSRF
                        || document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                body: JSON.stringify({ minutes: minutes }),
            })
                .then((r) => r.ok ? r.json() : Promise.reject(r))
                .then((data) => {
                    window.ATTEMPT_INITIAL_REMAINING_SECONDS = data.remaining_seconds;
                    ui.close();
                    runDeviceCheckThenBoot();
                })
                .catch(() => ui.fail('Could not save your time limit. Please try again.'));
        });
    } else {
        runDeviceCheckThenBoot();
    }
});
