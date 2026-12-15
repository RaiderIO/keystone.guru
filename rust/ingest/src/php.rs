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
}
