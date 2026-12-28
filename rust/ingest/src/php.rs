//! The PHP conversions the extraction relies on, so the facts come out the same.

/// `(int)$string`: leading whitespace, an optional sign, then as many digits as there are; 0
/// without digits.
pub fn int_cast(value: &str) -> i64 {
    let bytes = value
        .trim_start_matches([' ', '\t', '\n', '\r', '\x0b', '\x0c'])
        .as_bytes();
    let (negative, digits) = match bytes.first() {
        Some(b'-') => (true, &bytes[1..]),
        Some(b'+') => (false, &bytes[1..]),
        _ => (false, bytes),
    };

    let mut result: i64 = 0;
    for &byte in digits.iter().take_while(|byte| byte.is_ascii_digit()) {
        result = result
            .saturating_mul(10)
            .saturating_add(i64::from(byte - b'0'));
    }

    if negative { -result } else { result }
}

/// `(int)$float`: 0 for an infinite or not-a-number value, the low 64 bits outside the integer
/// range. Rust's own cast stops at the largest or lowest integer.
pub fn float_to_int(value: f64) -> i64 {
    const TWO_POW_64: f64 = 18_446_744_073_709_551_616.0;

    (value % TWO_POW_64) as i128 as i64
}

/// `hexdec($string)`: every character that is not a hexadecimal digit is skipped.
pub fn hexdec(value: &str) -> i64 {
    value
        .chars()
        .filter_map(|character| character.to_digit(16))
        .fold(0i64, |result, digit| {
            result.wrapping_mul(16).wrapping_add(i64::from(digit))
        })
}

/// `substr($string, $offset)` for a non-negative offset, on bytes.
pub fn substr_from(value: &str, offset: usize) -> &str {
    value.get(offset..).unwrap_or("")
}

/// `round($value, $places)` with the default `PHP_ROUND_HALF_UP`, as PHP 8.4 computes it: the
/// integral part is taken on `value * 10^places`, corrected when its neighbour divides back to
/// exactly `value`, and rounded up when `value` reaches the half-way edge.
pub fn round(value: f64, places: i32) -> f64 {
    if !value.is_finite() || value == 0.0 {
        return value;
    }

    let exponent = 10f64.powi(places.abs());
    let scaled = if places > 0 {
        value * exponent
    } else {
        value / exponent
    };
    let (mut integral, neighbour) = if value >= 0.0 {
        let integral = scaled.floor();
        (integral, integral + 1.0)
    } else {
        let integral = scaled.ceil();
        (integral, integral - 1.0)
    };
    let neighbour_value = if places > 0 {
        neighbour / exponent
    } else {
        neighbour * exponent
    };
    if neighbour_value == value {
        integral = neighbour;
    }

    if integral.abs() >= 1e16 {
        return value;
    }

    let half = integral + 0.5f64.copysign(integral);
    let edge = if places > 0 {
        (half / exponent).abs()
    } else {
        (half * exponent).abs()
    };
    if value.abs() >= edge {
        integral += 1f64.copysign(integral);
    }

    if places > 0 {
        integral / exponent
    } else {
        integral * exponent
    }
}

/// A float as `json_encode()` writes it with `serialize_precision = -1`: the shortest digits that
/// round-trip, without a fraction for an integral value (`5`, `-0`), in exponential form below
/// 1e-4 or from 1e17 on (`1.0e-5`, `1.0e+17`). `None` for NaN and infinity, where `json_encode()`
/// fails.
pub fn json_float(value: f64) -> Option<String> {
    if !value.is_finite() {
        return None;
    }

    // zend_dtoa breaks a tie between two shortest candidates to the even digit, Rust's shortest
    // form does not: the exact, correctly rounded form at the shortest length does
    let shortest = format!("{value:e}");
    let digit_count = shortest.split('e').next().map_or(1, |mantissa| {
        mantissa.chars().filter(char::is_ascii_digit).count()
    });
    let scientific = format!("{value:.*e}", digit_count - 1);
    let (mantissa, exponent) = scientific
        .split_once('e')
        .expect("the e format always writes an exponent");
    let negative = mantissa.starts_with('-');
    let digits: String = mantissa.chars().filter(char::is_ascii_digit).collect();
    let decimal_point: i32 = exponent.parse::<i32>().expect("a decimal exponent") + 1;

    let mut result = String::new();
    if negative {
        result.push('-');
    }
    if !(-3..=17).contains(&decimal_point) {
        let exponent = decimal_point - 1;
        result.push_str(&digits[..1]);
        result.push('.');
        result.push_str(if digits.len() > 1 { &digits[1..] } else { "0" });
        result.push_str(if exponent < 0 { "e-" } else { "e+" });
        result.push_str(&exponent.abs().to_string());
    } else if decimal_point <= 0 {
        result.push_str("0.");
        result.push_str(&"0".repeat(decimal_point.unsigned_abs() as usize));
        result.push_str(&digits);
    } else {
        let decimal_point = decimal_point as usize;
        if digits.len() <= decimal_point {
            result.push_str(&digits);
            result.push_str(&"0".repeat(decimal_point - digits.len()));
        } else {
            result.push_str(&digits[..decimal_point]);
            result.push('.');
            result.push_str(&digits[decimal_point..]);
        }
    }

    Some(result)
}

/// `$value ** 2`: PHP calls libm `pow()`, which differs from `value * value` in the last bit for
/// about 0.1% of values. The opaque exponent keeps the compiler from folding it into a multiply.
pub fn square(value: f64) -> f64 {
    value.powf(std::hint::black_box(2.0))
}

/// `100 * $current / $max` on PHP ints: an exact quotient stays an int, so it is converted once.
pub fn percentage(current: i64, max: i64) -> f64 {
    match current.checked_mul(100) {
        Some(scaled) if scaled % max == 0 => (scaled / max) as f64,
        Some(scaled) => scaled as f64 / max as f64,
        None => 100.0 * current as f64 / max as f64,
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn int_cast_given_leading_digits_returns_them() {
        assert_eq!(int_cast("128652"), 128652);
        assert_eq!(int_cast(" 12abc"), 12);
        assert_eq!(int_cast("-5"), -5);
        assert_eq!(int_cast("0000000005"), 5);
        assert_eq!(int_cast("abc"), 0);
        assert_eq!(int_cast(""), 0);
    }

    #[test]
    fn float_to_int_given_values_an_integer_cannot_hold_returns_what_php_returns() {
        // PHP 8.4's `(int)$value` in the app container
        for (value, int) in [
            (f64::INFINITY, 0),
            (f64::NEG_INFINITY, 0),
            (f64::NAN, 0),
            (1e300, 0),
            (1e19, -8_446_744_073_709_551_616),
            (-1e19, 8_446_744_073_709_551_616),
            (1e25, 1_590_897_979_265_384_448),
            (9_223_372_036_854_775_808.0, i64::MIN),
            (1_048_575.0, 1_048_575),
            (-3.0, -3),
        ] {
            assert_eq!(float_to_int(value), int, "{value}");
        }
    }

    #[test]
    fn hexdec_given_non_hex_characters_skips_them() {
        assert_eq!(hexdec("a48"), 0xa48);
        assert_eq!(hexdec("10a48"), 0x10a48);
        assert_eq!(hexdec("x1g2"), 0x12);
        assert_eq!(hexdec(""), 0);
    }

    #[test]
    fn substr_from_given_short_string_returns_empty() {
        assert_eq!(substr_from("0xa48", 2), "a48");
        assert_eq!(substr_from("0", 2), "");
    }

    #[test]
    fn round_given_half_way_values_rounds_them_away_from_zero() {
        assert_eq!(round(0.05, 1), 0.1);
        assert_eq!(round(-0.05, 1), -0.1);
        assert_eq!(round(0.285, 2), 0.29);
        assert_eq!(round(1.45, 1), 1.5);
        assert_eq!(round(33.333_333_333_333_336, 1), 33.3);
        assert!(round(-0.04, 1).is_sign_negative());
        assert_eq!(round(9e17, 1), 9e17);
    }

    #[test]
    fn json_float_given_edge_cases_writes_them_as_php_does() {
        assert_eq!(json_float(5.0).as_deref(), Some("5"));
        assert_eq!(json_float(-0.0).as_deref(), Some("-0"));
        assert_eq!(json_float(0.0).as_deref(), Some("0"));
        assert_eq!(json_float(12.5).as_deref(), Some("12.5"));
        assert_eq!(
            json_float(0.1 + 0.2).as_deref(),
            Some("0.30000000000000004")
        );
        assert_eq!(json_float(0.0001).as_deref(), Some("0.0001"));
        assert_eq!(json_float(0.00001).as_deref(), Some("1.0e-5"));
        assert_eq!(json_float(1e16).as_deref(), Some("10000000000000000"));
        assert_eq!(json_float(1e17).as_deref(), Some("1.0e+17"));
        assert_eq!(json_float(1e25).as_deref(), Some("1.0e+25"));
        assert_eq!(
            json_float(123_456_789_012_345_680.0).as_deref(),
            Some("1.2345678901234568e+17")
        );
        assert_eq!(json_float(-2.5e-7).as_deref(), Some("-2.5e-7"));
        // Exactly half-way between ...996.2 and ...996.3: PHP takes the even digit
        assert_eq!(
            json_float(f64::from_bits(0x430e_75e2_7d42_fae2)).as_deref(),
            Some("1071733115739996.2")
        );
    }

    #[test]
    fn json_float_given_a_non_finite_value_returns_none() {
        assert_eq!(json_float(f64::NAN), None);
        assert_eq!(json_float(f64::INFINITY), None);
        assert_eq!(json_float(f64::NEG_INFINITY), None);
    }

    #[test]
    fn square_given_values_where_pow_differs_from_a_multiply_returns_what_pow_returns() {
        // PHP 8.4's `$value ** 2` in the app container, glibc's pow()
        for (value, square) in [
            (0xc043_83d7_0a3d_70a8_u64, 0x4097_cd5d_14e3_bcdd_u64),
            (0xc041_5fff_ffff_ffe0, 0x4092_de3f_ffff_ffba),
            (0x403a_c000_0000_0020, 0x4086_5c80_0000_0035),
        ] {
            assert_eq!(super::square(f64::from_bits(value)).to_bits(), square);
        }
    }

    #[test]
    fn percentage_given_an_exact_quotient_keeps_it_exact() {
        assert_eq!(percentage(1, 2), 50.0);
        assert_eq!(percentage(1, 3), 100.0 / 3.0);
        assert_eq!(percentage(-1, 10_000), -0.01);
        assert_eq!(
            percentage(9_007_199_254_740_993, 100),
            9_007_199_254_740_992.0
        );
    }
}
