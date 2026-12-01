<?php

namespace Tests\Unit\Architecture;

use PhpToken;

/**
 * Finds the reads of request state that `.claude/CLAUDE.md` "Request state stays in the request layer"
 * keeps out of the layers below `app/Http/`, in the source of one PHP file.
 *
 * Works on tokens with the file's `use` imports resolved, so a class constant such as
 * `Illuminate\Http\Request::METHOD_GET`, a method named `request()`, or a class whose name merely ends in
 * `Session` is not mistaken for a read.
 */
final class RequestStateDetector
{
    public const string FORM_AUTH_FACADE          = 'Auth::';
    public const string FORM_REQUEST_FACADE       = 'Request::';
    public const string FORM_SESSION_FACADE       = 'Session::';
    public const string FORM_COOKIE_FACADE        = 'Cookie::';
    public const string FORM_GATE_FACADE          = 'Gate:: without forUser()';
    public const string FORM_PENNANT_FEATURE      = 'Feature:: without for()';
    public const string FORM_HELPER_AUTH          = 'auth()';
    public const string FORM_HELPER_REQUEST       = 'request()';
    public const string FORM_HELPER_SESSION       = 'session()';
    public const string FORM_HELPER_COOKIE        = 'cookie()';
    public const string FORM_SUPERGLOBAL_COOKIE   = '$_COOKIE';
    public const string FORM_SUPERGLOBAL_SESSION  = '$_SESSION';
    public const string FORM_REQUEST_VIEW_CONTEXT = 'RequestViewContext';

    /**
     * Gate methods that define abilities rather than check one for the current user.
     *
     * @var array<int, string>
     */
    private const array GATE_METHODS_WITHOUT_USER = ['foruser', 'define', 'policy', 'resource', 'before', 'after', 'has'];

    /**
     * Pennant methods that do not resolve a feature for the implicit current-user scope.
     *
     * @var array<int, string>
     */
    private const array PENNANT_METHODS_WITHOUT_SCOPE = ['for', 'define', 'defined', 'stored', 'purge', 'flushcache', 'discover', 'resolvescopeusing', 'usemorphmap', 'serializescope'];

    /**
     * Lower-cased fully qualified class name => [form, methods that are no read]. The bare names are
     * Laravel's global aliases (`Facade::defaultAliases()`), reached by `\Auth::` or an unimported `Auth::`.
     *
     * @var array<string, array{string, array<int, string>}>
     */
    private const array STATIC_CALL_CLASSES = [
        'illuminate\support\facades\auth'    => [self::FORM_AUTH_FACADE, []],
        'auth'                               => [self::FORM_AUTH_FACADE, []],
        'illuminate\support\facades\request' => [self::FORM_REQUEST_FACADE, []],
        'request'                            => [self::FORM_REQUEST_FACADE, []],
        'illuminate\support\facades\session' => [self::FORM_SESSION_FACADE, []],
        'session'                            => [self::FORM_SESSION_FACADE, []],
        'illuminate\support\facades\cookie'  => [self::FORM_COOKIE_FACADE, []],
        'cookie'                             => [self::FORM_COOKIE_FACADE, []],
        'illuminate\support\facades\gate'    => [self::FORM_GATE_FACADE, self::GATE_METHODS_WITHOUT_USER],
        'gate'                               => [self::FORM_GATE_FACADE, self::GATE_METHODS_WITHOUT_USER],
        'laravel\pennant\feature'            => [self::FORM_PENNANT_FEATURE, self::PENNANT_METHODS_WITHOUT_SCOPE],
    ];

    /** @var array<string, string> */
    private const array HELPER_FUNCTIONS = [
        'auth'    => self::FORM_HELPER_AUTH,
        'request' => self::FORM_HELPER_REQUEST,
        'session' => self::FORM_HELPER_SESSION,
        'cookie'  => self::FORM_HELPER_COOKIE,
    ];

    /** @var array<string, string> */
    private const array SUPERGLOBALS = [
        '$_COOKIE'  => self::FORM_SUPERGLOBAL_COOKIE,
        '$_SESSION' => self::FORM_SUPERGLOBAL_SESSION,
    ];

    /** @var array<int, string> */
    private const array REQUEST_VIEW_CONTEXT_CLASSES = [
        'app\service\view\requestviewcontext',
        'app\service\view\requestviewcontextinterface',
    ];

    /**
     * Tokens before a `name(` that make it something other than a call to a global function.
     *
     * @var array<int, int|string>
     */
    private const array NOT_A_FUNCTION_CALL_AFTER = [
        T_OBJECT_OPERATOR,
        T_NULLSAFE_OBJECT_OPERATOR,
        T_DOUBLE_COLON,
        T_FUNCTION,
        T_NEW,
        T_CONST,
    ];

    /** @var array<int, int> */
    private const array NAME_TOKENS = [
        T_STRING,
        T_NAME_QUALIFIED,
        T_NAME_FULLY_QUALIFIED,
        T_NAME_RELATIVE,
    ];

    /**
     * @return list<array{line: int, form: string}>
     */
    public static function detect(string $source): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($source),
            static fn(PhpToken $token): bool => !$token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]),
        ));

        $namespace  = '';
        $imports    = [];
        $braceDepth = 0;
        $hits       = [];
        $count      = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if ($token->text === '{' || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $braceDepth++;

                continue;
            }

            if ($token->text === '}') {
                $braceDepth--;

                continue;
            }

            if ($token->is(T_NAMESPACE) && isset($tokens[$i + 1]) && $tokens[$i + 1]->is([T_STRING, T_NAME_QUALIFIED])) {
                $namespace = $tokens[$i + 1]->text;
                $imports   = [];
                $i++;

                continue;
            }

            // Only a top-level `use` imports a class; inside a class it pulls in a trait, after a closure it
            // binds variables
            if ($token->is(T_USE) && $braceDepth === 0) {
                $i = self::readImports($tokens, $i, $imports);

                continue;
            }

            if ($token->is(T_VARIABLE) && isset(self::SUPERGLOBALS[$token->text])) {
                $hits[] = ['line' => $token->line, 'form' => self::SUPERGLOBALS[$token->text]];

                continue;
            }

            if (!$token->is(self::NAME_TOKENS)) {
                continue;
            }

            $previous = $tokens[$i - 1] ?? null;
            $next     = $tokens[$i + 1] ?? null;

            // The name a class, interface, trait or enum is declared under is not a reference to it
            if ($previous !== null && $previous->is([T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM])) {
                continue;
            }

            if ($previous !== null && $previous->is(self::NOT_A_FUNCTION_CALL_AFTER)) {
                continue;
            }

            $className = self::resolveClassName($token, $namespace, $imports);

            if (in_array($className, self::REQUEST_VIEW_CONTEXT_CLASSES, true)) {
                $hits[] = ['line' => $token->line, 'form' => self::FORM_REQUEST_VIEW_CONTEXT];

                continue;
            }

            if ($next !== null && $next->is(T_DOUBLE_COLON)) {
                $hit = self::detectStaticCall($tokens, $i, $className);
                if ($hit !== null) {
                    $hits[] = ['line' => $token->line, 'form' => $hit];
                }

                continue;
            }

            if ($next !== null && $next->text === '(') {
                // A namespace-qualified name keeps its namespace here, so only the global helpers match
                $functionName = strtolower(ltrim($token->text, '\\'));

                if (isset(self::HELPER_FUNCTIONS[$functionName])) {
                    $hits[] = ['line' => $token->line, 'form' => self::HELPER_FUNCTIONS[$functionName]];
                }
            }
        }

        return $hits;
    }

    /**
     * @param list<PhpToken> $tokens
     */
    private static function detectStaticCall(array $tokens, int $nameIndex, string $className): ?string
    {
        if (!isset(self::STATIC_CALL_CLASSES[$className])) {
            return null;
        }

        $member = $tokens[$nameIndex + 2] ?? null;
        $after  = $tokens[$nameIndex + 3] ?? null;

        // `Request::METHOD_GET` and `Auth::class` are no calls. The member is matched on its text: a method
        // named like a keyword, such as Pennant's `for`, is not lexed as T_STRING
        if ($member === null || $after === null || $after->text !== '(' || preg_match('/^[a-z_]\w*$/i', $member->text) !== 1) {
            return null;
        }

        [$form, $methodsWithoutRead] = self::STATIC_CALL_CLASSES[$className];

        return in_array(strtolower($member->text), $methodsWithoutRead, true) ? null : $form;
    }

    /**
     * @param array<string, string> $imports Lower-cased alias => lower-cased fully qualified name.
     */
    private static function resolveClassName(PhpToken $token, string $namespace, array $imports): string
    {
        $name = strtolower($token->text);

        if ($token->is(T_NAME_FULLY_QUALIFIED)) {
            return ltrim($name, '\\');
        }

        if ($token->is(T_NAME_RELATIVE)) {
            return ltrim(sprintf('%s\\%s', strtolower($namespace), substr($name, strlen('namespace\\'))), '\\');
        }

        $parts = explode('\\', $name);
        if (isset($imports[$parts[0]])) {
            $parts[0] = $imports[$parts[0]];

            return implode('\\', $parts);
        }

        // An unimported bare facade name is Laravel's global alias: the file means `\Auth`, whatever
        // namespace it is in
        if (count($parts) === 1 && isset(self::STATIC_CALL_CLASSES[$name])) {
            return $name;
        }

        return ltrim(sprintf('%s\\%s', strtolower($namespace), $name), '\\');
    }

    /**
     * Reads one top-level `use` statement, including group imports, into $imports.
     *
     * @param list<PhpToken>        $tokens
     * @param array<string, string> $imports
     *
     * @return int The index of the statement's closing semicolon, or the token count when it has none.
     */
    private static function readImports(array $tokens, int $useIndex, array &$imports): int
    {
        $i     = $useIndex + 1;
        $count = count($tokens);

        // `use function` and `use const` import no class
        $importsClasses = !($tokens[$i]->is([T_FUNCTION, T_CONST]));

        $prefix  = '';
        $current = null;
        $alias   = null;
        $isAlias = false;
        /** @var list<array{string, string|null}> $entries */
        $entries = [];

        for (; $i < $count; $i++) {
            $token = $tokens[$i];

            if ($token->text === ';' || $token->text === ',' || $token->text === '}') {
                if ($current !== null) {
                    $entries[] = [$prefix . $current, $alias];
                }
                $current = null;
                $alias   = null;

                if ($token->text === ';') {
                    break;
                }
            } elseif ($token->is(T_AS)) {
                $isAlias = true;
            } elseif ($token->text === '{') {
                $prefix  = rtrim($current ?? '', '\\') . '\\';
                $current = null;
            } elseif ($token->is(self::NAME_TOKENS)) {
                if ($isAlias) {
                    $alias   = strtolower($token->text);
                    $isAlias = false;
                } else {
                    $current = $token->text;
                }
            } elseif ($token->is(T_NS_SEPARATOR)) {
                $current .= '\\';
            }
        }

        if ($importsClasses) {
            foreach ($entries as [$name, $entryAlias]) {
                $fullName = strtolower(ltrim($name, '\\'));
                $parts    = explode('\\', $fullName);

                $imports[$entryAlias ?? $parts[count($parts) - 1]] = $fullName;
            }
        }

        return $i;
    }
}
