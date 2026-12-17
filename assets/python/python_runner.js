/**
 * Python Classroom — Offline Browser Python 3 Runner & Auto-Grader (powered by local Skulpt)
 * Works 100% offline in Chrome/XAMPP without external CDN or server-side Python execution.
 */
(function (global) {
    'use strict';

    function normalizeOutput(str) {
        return String(str == null ? '' : str)
            .replace(/\r\n/g, '\n')
            .replace(/\r/g, '\n')
            .split('\n')
            .map(function (line) { return line.replace(/[ \t]+$/g, ''); })
            .join('\n')
            .trim();
    }

    function explainError(rawErr) {
        const msg = String(rawErr || 'เกิดข้อผิดพลาดระหว่างรันโค้ด');
        let hint = '';
        if (/SyntaxError|ParseError/i.test(msg)) {
            hint = 'คำแนะนำ: ตรวจสอบวงเล็บ ( ), เครื่องหมายคำพูด " ", หรือเครื่องหมายโคลอน : ท้ายคำสั่ง if / elif / else / for / while / def';
        } else if (/IndentationError/i.test(msg)) {
            hint = 'คำแนะนำ: ตรวจสอบการย่อหน้า (กดปุ่ม Tab หรือเว้นวรรค 4 ช่อง) ให้ตรงกันในแต่ละบล็อกคำสั่ง';
        } else if (/NameError/i.test(msg)) {
            hint = 'คำแนะนำ: มีชื่อตัวแปรหรือชื่อฟังก์ชันที่ยังไม่ได้ประกาศ หรือพิมพ์ตัวพิมพ์เล็ก-ใหญ่ไม่ตรงกัน';
        } else if (/ValueError/i.test(msg)) {
            hint = 'คำแนะนำ: ข้อมูลที่รับเข้าไม่สามารถแปลงชนิดได้ (เช่น แปลงข้อความที่ไม่ใช่ตัวเลขด้วย int() หรือ float())';
        } else if (/TypeError/i.test(msg)) {
            hint = 'คำแนะนำ: ชนิดข้อมูลไม่ตรงกัน เช่น นำข้อความ (str) มาบวกกับตัวเลข (int/float) โดยตรง ลองแปลงด้วย str() หรือ int()';
        } else if (/ZeroDivisionError/i.test(msg)) {
            hint = 'คำแนะนำ: เกิดการหารด้วยศูนย์ (0) กรุณาตรวจสอบตัวหารก่อนคำนวณ';
        } else if (/TimeLimitError/i.test(msg)) {
            hint = 'คำแนะนำ: โปรแกรมทำงานนานเกินกำหนด อาจเกิดการวนซ้ำไม่รู้จบ (Infinite Loop) ในคำสั่ง while ตรวจสอบเงื่อนไขหยุดลูปอีกครั้ง';
        } else if (/IndexError/i.test(msg)) {
            hint = 'คำแนะนำ: อ้างอิงตำแหน่งข้อมูลเกินขนาดของลิสต์หรือข้อความ';
        }
        return { message: msg, hint: hint };
    }

    function builtinRead(filename) {
        if (typeof Sk === 'undefined' || !Sk.builtinFiles || !Sk.builtinFiles.files[filename]) {
            throw new Error("ไม่พบโมดูลมาตรฐาน: '" + filename + "'");
        }
        return Sk.builtinFiles.files[filename];
    }

    async function run(code, options) {
        const opts = options || {};
        if (typeof Sk === 'undefined') {
            return {
                ok: false,
                output: '',
                error: 'ไม่พบตัวรัน Python (Skulpt) กรุณารีเฟรชหน้าเว็บ',
                hint: ''
            };
        }

        const src = String(code || '');
        if (src.trim() === '') {
            return {
                ok: false,
                output: '',
                error: 'ยังไม่มีโค้ด Python ให้รัน กรุณาพิมพ์โค้ดก่อนกดปุ่มรัน',
                hint: ''
            };
        }

        let queue = [];
        if (Array.isArray(opts.stdinLines)) {
            queue = opts.stdinLines.map(function (v) { return String(v); });
        } else if (typeof opts.stdinText === 'string' && opts.stdinText !== '') {
            queue = opts.stdinText.replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n');
        }

        let inputIdx = 0;
        let outputBuf = '';
        let transcriptBuf = '';
        const timeoutMs = Number(opts.timeoutMs) > 0 ? Number(opts.timeoutMs) : 4000;
        const interactive = Boolean(opts.interactive);
        const onPrompt = typeof opts.onPrompt === 'function' ? opts.onPrompt : null;
        const maxOutputChars = 20000;

        Sk.pre = null;
        Sk.configure({
            output: function (text) {
                if (outputBuf.length < maxOutputChars) {
                    outputBuf += text;
                    transcriptBuf += text;
                }
            },
            read: builtinRead,
            __future__: Sk.python3,
            execLimit: timeoutMs,
            inputfunTakesPrompt: true,
            inputfun: function (promptText) {
                if (inputIdx < queue.length) {
                    const val = queue[inputIdx++];
                    if (interactive) {
                        transcriptBuf += (promptText ? String(promptText) : '') + val + '\n';
                    }
                    return Promise.resolve(val);
                }
                if (interactive) {
                    if (onPrompt) {
                        return Promise.resolve(onPrompt(promptText || 'กรอกข้อมูล (input):')).then(function (val) {
                            const s = val == null ? '' : String(val);
                            transcriptBuf += (promptText ? String(promptText) : '') + s + '\n';
                            return s;
                        });
                    }
                    const entered = global.prompt(promptText || 'กรอกข้อมูลสำหรับ input():', '');
                    const s = entered == null ? '' : String(entered);
                    transcriptBuf += (promptText ? String(promptText) : '') + s + '\n';
                    return Promise.resolve(s);
                }
                // In non-interactive test mode, return empty string if stdin exhausted
                return Promise.resolve('');
            }
        });

        try {
            await Sk.misceval.asyncToPromise(function () {
                return Sk.importMainWithBody('<stdin>', false, src, true);
            });
            return {
                ok: true,
                output: outputBuf,
                transcript: transcriptBuf,
                error: '',
                hint: ''
            };
        } catch (err) {
            const explained = explainError(err && err.toString ? err.toString() : String(err));
            return {
                ok: false,
                output: outputBuf,
                transcript: transcriptBuf,
                error: explained.message,
                hint: explained.hint
            };
        }
    }

    async function runTestCases(code, testCases, timeoutMs) {
        const cases = Array.isArray(testCases) ? testCases : [];
        const results = [];
        let passed = 0;

        for (let i = 0; i < cases.length; i++) {
            const tc = cases[i] || {};
            const label = String(tc.label || ('ชุดทดสอบที่ ' + (i + 1)));
            const stdinStr = tc.stdin != null ? String(tc.stdin) : '';
            const expectedRaw = tc.expected_output != null ? String(tc.expected_output) : '';
            const stdinLines = stdinStr === '' ? [] : stdinStr.replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n');

            const res = await run(code, {
                stdinLines: stdinLines,
                interactive: false,
                timeoutMs: timeoutMs || 3500
            });

            const expectedNorm = normalizeOutput(expectedRaw);
            const actualNorm = normalizeOutput(res.output);
            let ok = false;

            if (res.ok) {
                if (tc.match_mode === 'contains') {
                    ok = actualNorm.indexOf(expectedNorm) !== -1;
                } else {
                    ok = actualNorm === expectedNorm;
                }
            }

            if (ok) {
                passed++;
            }

            results.push({
                index: i + 1,
                label: label,
                stdin: stdinStr,
                expected: expectedRaw,
                actual: res.ok ? res.output : '',
                ok: ok,
                error: res.ok ? '' : res.error,
                hint: res.ok ? '' : res.hint
            });
        }

        const total = cases.length;
        const percent = total > 0 ? Math.round((passed * 100) / total) : 0;

        return {
            passed: passed,
            total: total,
            percent: percent,
            results: results
        };
    }

    global.PyClassroomRunner = {
        run: run,
        runTestCases: runTestCases,
        normalizeOutput: normalizeOutput,
        explainError: explainError
    };
})(window);
