// Show / hide password
    document.querySelectorAll('.toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.dataset.target);
            input.type = input.type === 'password' ? 'text' : 'password';
        });
    });

    var np = document.getElementById('new_password');
    var cp = document.getElementById('confirm_password');
    var bars = document.querySelectorAll('#meter span');
    var meterText = document.getElementById('meterText');
    var matchText = document.getElementById('matchText');
    var colors = ['#ef4444', '#f97316', '#eab308', '#10b981'];
    var labels = ['Weak', 'Fair', 'Good', 'Strong'];

    function rules(v) {
        return {
            len: v.length >= 8,
            letter: /[A-Za-z]/.test(v),
            num: /\d/.test(v),
            mix: /[A-Z]/.test(v) && /[^A-Za-z0-9]/.test(v)
        };
    }

    function update() {
        var v = np.value, r = rules(v);

        document.querySelectorAll('#rules li').forEach(function (li) {
            li.classList.toggle('met', r[li.dataset.rule]);
        });

        var score = 0;
        if (r.len) score++;
        if (r.letter && r.num) score++;
        if (r.mix) score++;
        if (v.length >= 12) score++;
        if (!v) score = 0;

        bars.forEach(function (b, i) {
            b.style.background = i < score ? colors[score - 1] : '#f0f0f3';
        });
        meterText.textContent = 'Strength: ' + (score ? labels[score - 1] : '—');

        if (cp.value) {
            var ok = cp.value === v;
            matchText.textContent = ok ? 'Passwords match ✓' : 'Passwords do not match';
            matchText.className = 'match ' + (ok ? 'ok' : 'bad');
        } else {
            matchText.textContent = '';
        }
    }

    np.addEventListener('input', update);
    cp.addEventListener('input', update);
