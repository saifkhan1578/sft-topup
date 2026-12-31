/*
 * SFT QR — tiny self-contained QR code encoder (byte mode, versions 1-20, ECC L/M/Q/H).
 * No network, no CDN: the QR is computed in the visitor's own browser.
 *
 *   var qr = SFTQR.encode('https://example.com/h/abc123', 'M');
 *   qr.size            -> number of modules per side
 *   qr.modules[y][x]   -> true = dark module
 *   SFTQR.draw(ctx, qr, x, y, boxSize, {dark:'#000', light:'#fff', quiet:4})
 */
(function (root) {
    'use strict';

    var ECC_ORDER = { L: 0, M: 1, Q: 2, H: 3 };
    var ECC_FORMAT_BITS = { L: 1, M: 0, Q: 3, H: 2 };
    // index = version (index 0 unused) ; rows = L, M, Q, H
    var ECC_CODEWORDS_PER_BLOCK = [
        [-1, 7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28],
        [-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26],
        [-1, 13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30],
        [-1, 17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28]
    ];
    var NUM_ERROR_CORRECTION_BLOCKS = [
        [-1, 1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8],
        [-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16],
        [-1, 1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20],
        [-1, 1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25]
    ];
    var MAX_VERSION = 20;

    function utf8Bytes(str) {
        var out = [];
        var s = unescape(encodeURIComponent(String(str)));
        for (var i = 0; i < s.length; i++) out.push(s.charCodeAt(i));
        return out;
    }

    function getNumRawDataModules(ver) {
        var result = (16 * ver + 128) * ver + 64;
        if (ver >= 2) {
            var numAlign = Math.floor(ver / 7) + 2;
            result -= (25 * numAlign - 10) * numAlign - 55;
            if (ver >= 7) result -= 36;
        }
        return result;
    }

    function getNumDataCodewords(ver, ecl) {
        return Math.floor(getNumRawDataModules(ver) / 8) - ECC_CODEWORDS_PER_BLOCK[ECC_ORDER[ecl]][ver] * NUM_ERROR_CORRECTION_BLOCKS[ECC_ORDER[ecl]][ver];
    }

    // ---- Reed-Solomon over GF(256), polynomial 0x11D ----
    function gfMul(x, y) {
        var z = 0;
        for (var i = 7; i >= 0; i--) {
            z = (z << 1) ^ ((z >>> 7) * 0x11D);
            z ^= ((y >>> i) & 1) * x;
        }
        return z & 0xFF;
    }

    function rsDivisor(degree) {
        var result = [];
        for (var i = 0; i < degree - 1; i++) result.push(0);
        result.push(1);
        var root = 1;
        for (var k = 0; k < degree; k++) {
            for (var j = 0; j < result.length; j++) {
                result[j] = gfMul(result[j], root);
                if (j + 1 < result.length) result[j] ^= result[j + 1];
            }
            root = gfMul(root, 0x02);
        }
        return result;
    }

    function rsRemainder(data, divisor) {
        var result = divisor.map(function () { return 0; });
        data.forEach(function (b) {
            var factor = b ^ result.shift();
            result.push(0);
            divisor.forEach(function (coef, i) { result[i] ^= gfMul(coef, factor); });
        });
        return result;
    }

    function addEccAndInterleave(data, ver, ecl) {
        var e = ECC_ORDER[ecl];
        var numBlocks = NUM_ERROR_CORRECTION_BLOCKS[e][ver];
        var blockEccLen = ECC_CODEWORDS_PER_BLOCK[e][ver];
        var rawCodewords = Math.floor(getNumRawDataModules(ver) / 8);
        var numShortBlocks = numBlocks - rawCodewords % numBlocks;
        var shortBlockLen = Math.floor(rawCodewords / numBlocks);
        var blocks = [];
        var rsDiv = rsDivisor(blockEccLen);
        for (var i = 0, k = 0; i < numBlocks; i++) {
            var dat = data.slice(k, k + shortBlockLen - blockEccLen + (i < numShortBlocks ? 0 : 1));
            k += dat.length;
            var ecc = rsRemainder(dat, rsDiv);
            if (i < numShortBlocks) dat.push(0);
            blocks.push(dat.concat(ecc));
        }
        var result = [];
        for (var x = 0; x < blocks[0].length; x++) {
            for (var j = 0; j < blocks.length; j++) {
                if (x !== shortBlockLen - blockEccLen || j >= numShortBlocks) result.push(blocks[j][x]);
            }
        }
        return result;
    }

    function alignmentPositions(ver) {
        if (ver === 1) return [];
        var numAlign = Math.floor(ver / 7) + 2;
        var size = ver * 4 + 17;
        var step = (ver === 32) ? 26 : Math.ceil((ver * 4 + 4) / (numAlign * 2 - 2)) * 2;
        var result = [6];
        for (var pos = size - 7; result.length < numAlign; pos -= step) result.splice(1, 0, pos);
        return result;
    }

    function bit(x, i) { return ((x >>> i) & 1) !== 0; }

    function buildMatrix(ver, ecl, codewords) {
        var size = ver * 4 + 17;
        var modules = [], isFn = [];
        for (var y = 0; y < size; y++) {
            modules.push(new Array(size).fill(false));
            isFn.push(new Array(size).fill(false));
        }
        function setFn(x, y, dark) { modules[y][x] = dark; isFn[y][x] = true; }

        // timing patterns
        for (var i = 0; i < size; i++) { setFn(6, i, i % 2 === 0); setFn(i, 6, i % 2 === 0); }
        // finder patterns (with separators)
        function finder(cx, cy) {
            for (var dy = -4; dy <= 4; dy++) {
                for (var dx = -4; dx <= 4; dx++) {
                    var dist = Math.max(Math.abs(dx), Math.abs(dy));
                    var xx = cx + dx, yy = cy + dy;
                    if (xx >= 0 && xx < size && yy >= 0 && yy < size) setFn(xx, yy, dist !== 2 && dist !== 4);
                }
            }
        }
        finder(3, 3); finder(size - 4, 3); finder(3, size - 4);
        // alignment patterns
        var ap = alignmentPositions(ver), n = ap.length;
        for (var a = 0; a < n; a++) {
            for (var b = 0; b < n; b++) {
                if ((a === 0 && b === 0) || (a === 0 && b === n - 1) || (a === n - 1 && b === 0)) continue;
                for (var dy2 = -2; dy2 <= 2; dy2++) {
                    for (var dx2 = -2; dx2 <= 2; dx2++) setFn(ap[a] + dx2, ap[b] + dy2, Math.max(Math.abs(dx2), Math.abs(dy2)) !== 1);
                }
            }
        }

        function drawFormat(mask) {
            var data = (ECC_FORMAT_BITS[ecl] << 3) | mask;
            var rem = data;
            for (var k = 0; k < 10; k++) rem = (rem << 1) ^ ((rem >>> 9) * 0x537);
            var bits = ((data << 10) | rem) ^ 0x5412;
            for (var q = 0; q <= 5; q++) setFn(8, q, bit(bits, q));
            setFn(8, 7, bit(bits, 6)); setFn(8, 8, bit(bits, 7)); setFn(7, 8, bit(bits, 8));
            for (var q2 = 9; q2 < 15; q2++) setFn(14 - q2, 8, bit(bits, q2));
            for (var q3 = 0; q3 < 8; q3++) setFn(size - 1 - q3, 8, bit(bits, q3));
            for (var q4 = 8; q4 < 15; q4++) setFn(8, size - 15 + q4, bit(bits, q4));
            setFn(8, size - 8, true);
        }
        drawFormat(0); // reserve the format area

        if (ver >= 7) {
            var rem2 = ver;
            for (var r = 0; r < 12; r++) rem2 = (rem2 << 1) ^ ((rem2 >>> 11) * 0x1F25);
            var vbits = (ver << 12) | rem2;
            for (var v = 0; v < 18; v++) {
                var color = bit(vbits, v), aa = size - 11 + v % 3, bb = Math.floor(v / 3);
                setFn(aa, bb, color); setFn(bb, aa, color);
            }
        }

        // place the data zig-zag
        var idx = 0;
        for (var right = size - 1; right >= 1; right -= 2) {
            if (right === 6) right = 5;
            for (var vert = 0; vert < size; vert++) {
                for (var j = 0; j < 2; j++) {
                    var x = right - j;
                    var upward = ((right + 1) & 2) === 0;
                    var y = upward ? size - 1 - vert : vert;
                    if (!isFn[y][x] && idx < codewords.length * 8) {
                        modules[y][x] = bit(codewords[idx >>> 3], 7 - (idx & 7));
                        idx++;
                    }
                }
            }
        }

        function applyMask(mask) {
            for (var yy = 0; yy < size; yy++) {
                for (var xx = 0; xx < size; xx++) {
                    var inv;
                    switch (mask) {
                        case 0: inv = (xx + yy) % 2 === 0; break;
                        case 1: inv = yy % 2 === 0; break;
                        case 2: inv = xx % 3 === 0; break;
                        case 3: inv = (xx + yy) % 3 === 0; break;
                        case 4: inv = (Math.floor(xx / 3) + Math.floor(yy / 2)) % 2 === 0; break;
                        case 5: inv = xx * yy % 2 + xx * yy % 3 === 0; break;
                        case 6: inv = (xx * yy % 2 + xx * yy % 3) % 2 === 0; break;
                        default: inv = ((xx + yy) % 2 + xx * yy % 3) % 2 === 0;
                    }
                    if (!isFn[yy][xx] && inv) modules[yy][xx] = !modules[yy][xx];
                }
            }
        }

        // simplified penalty score (runs, 2x2 blocks, dark/light balance)
        function penalty() {
            var score = 0, dark = 0, x2, y2;
            for (y2 = 0; y2 < size; y2++) {
                var run = 1;
                for (x2 = 0; x2 < size; x2++) {
                    if (modules[y2][x2]) dark++;
                    if (x2 > 0 && modules[y2][x2] === modules[y2][x2 - 1]) { run++; if (run === 5) score += 3; else if (run > 5) score++; } else run = 1;
                }
            }
            for (x2 = 0; x2 < size; x2++) {
                var run2 = 1;
                for (y2 = 1; y2 < size; y2++) {
                    if (modules[y2][x2] === modules[y2 - 1][x2]) { run2++; if (run2 === 5) score += 3; else if (run2 > 5) score++; } else run2 = 1;
                }
            }
            for (y2 = 0; y2 < size - 1; y2++) {
                for (x2 = 0; x2 < size - 1; x2++) {
                    var c = modules[y2][x2];
                    if (c === modules[y2][x2 + 1] && c === modules[y2 + 1][x2] && c === modules[y2 + 1][x2 + 1]) score += 3;
                }
            }
            var total = size * size;
            score += Math.floor(Math.abs(dark * 20 - total * 10) / total) * 10;
            return score;
        }

        var bestMask = 0, bestScore = Infinity;
        for (var m = 0; m < 8; m++) {
            applyMask(m); drawFormat(m);
            var p = penalty();
            if (p < bestScore) { bestScore = p; bestMask = m; }
            applyMask(m); // undo (XOR is its own inverse)
        }
        applyMask(bestMask); drawFormat(bestMask);
        return { size: size, modules: modules, version: ver, mask: bestMask };
    }

    function encode(text, ecl) {
        ecl = ECC_ORDER.hasOwnProperty(ecl) ? ecl : 'M';
        var bytes = utf8Bytes(text);
        var ver, capBits;
        for (ver = 1; ver <= MAX_VERSION; ver++) {
            capBits = getNumDataCodewords(ver, ecl) * 8;
            var ccBits = ver < 10 ? 8 : 16;
            if (4 + ccBits + bytes.length * 8 <= capBits) break;
        }
        if (ver > MAX_VERSION) throw new Error('QR: text too long');
        var bits = [];
        function put(val, len) { for (var i = len - 1; i >= 0; i--) bits.push((val >>> i) & 1); }
        put(4, 4);                              // byte mode
        put(bytes.length, ver < 10 ? 8 : 16);   // character count
        bytes.forEach(function (b) { put(b, 8); });
        put(0, Math.min(4, capBits - bits.length));
        put(0, (8 - bits.length % 8) % 8);
        for (var pad = 0xEC; bits.length < capBits; pad ^= 0xEC ^ 0x11) put(pad, 8);
        var data = [];
        for (var i = 0; i < bits.length; i += 8) {
            var v = 0;
            for (var j = 0; j < 8; j++) v = (v << 1) | bits[i + j];
            data.push(v);
        }
        return buildMatrix(ver, ecl, addEccAndInterleave(data, ver, ecl));
    }

    // Draws the QR inside a box of boxSize x boxSize pixels (centred, with a quiet zone).
    function draw(ctx, qr, x, y, boxSize, opt) {
        opt = opt || {};
        var quiet = opt.quiet == null ? 4 : opt.quiet;
        var cells = qr.size + quiet * 2;
        var px = Math.max(1, Math.floor(boxSize / cells));
        var used = px * cells, ox = x + Math.floor((boxSize - used) / 2), oy = y + Math.floor((boxSize - used) / 2);
        if (opt.light !== null) { ctx.fillStyle = opt.light || '#ffffff'; ctx.fillRect(ox, oy, used, used); }
        ctx.fillStyle = opt.dark || '#000000';
        for (var yy = 0; yy < qr.size; yy++) {
            for (var xx = 0; xx < qr.size; xx++) {
                if (qr.modules[yy][xx]) ctx.fillRect(ox + (xx + quiet) * px, oy + (yy + quiet) * px, px, px);
            }
        }
        return used;
    }

    var api = { encode: encode, draw: draw };
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    root.SFTQR = api;
})(typeof window !== 'undefined' ? window : this);
