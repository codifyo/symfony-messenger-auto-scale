<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Command;

use Codifyo\SymfonyMessengerAutoScale\SupervisorPoolConfig;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Generates the configuration running the supervisor as a service (systemd unit or supervisord program), with a stop
 * timeout matching the stop_deadline of the pools. It never installs anything: it prints the configuration, or writes
 * it with --output.
 */
#[AsCommand(
    name: 'messenger-auto-scale:setup',
    description: 'Generate the systemd or supervisord configuration running the supervisor as a service.',
)]
final class SetupCommand extends Command
{
    public const SYSTEMD = 'systemd';
    public const SUPERVISORD = 'supervisord';

    /** Seconds given to the supervisor after the longest stop_deadline: killing the workers and exiting. */
    public const STOP_TIMEOUT_MARGIN = 30;

    /** supervisord has no infinite stopwaitsecs: one day. */
    private const SUPERVISORD_MAX_STOP_WAIT = 86400;

    /** @param list<SupervisorPoolConfig> $poolConfigs */
    public function __construct(
        private readonly array $poolConfigs,
        private readonly string $consolePath,
        private readonly string $projectDir,
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('type', InputArgument::REQUIRED, 'The process manager: "systemd" or "supervisord"', null, [self::SYSTEMD, self::SUPERVISORD])
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Write the configuration to this file instead of printing it')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Overwrite the --output file if it exists')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Name of the service (systemd) or program (supervisord)', 'messenger-auto-scale')
            ->addOption('user', null, InputOption::VALUE_REQUIRED, 'User running the supervisor and its workers (default: the current user)')
            ->addOption('php', null, InputOption::VALUE_REQUIRED, 'PHP binary (default: the one running this command)')
            ->addOption('app-env', null, InputOption::VALUE_REQUIRED, 'APP_ENV of the supervisor (default: the current environment)')
            ->setHelp(<<<'HELP'
                Prints the configuration running <info>messenger-auto-scale:consume</info> as a service, or writes it with
                <info>--output</info>. Nothing is installed: review the file, then install it (the steps are printed on
                the error output).

                The stop timeout of the service is the longest <info>stop_deadline</info> of the pools plus 30 seconds
                (infinite when a pool waits indefinitely), so that the process manager does not kill the workers while
                the supervisor stops them gracefully. Regenerate the file when you change the stop deadlines.

                  <info>php %command.full_name% systemd</info>
                  <info>php %command.full_name% systemd --user=www-data --output=/etc/systemd/system/messenger-auto-scale.service</info>
                  <info>php %command.full_name% supervisord --output=/etc/supervisor/conf.d/messenger-auto-scale.conf</info>
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $type = $input->getArgument('type');
        if (self::SYSTEMD !== $type && self::SUPERVISORD !== $type) {
            throw new InvalidArgumentException(\sprintf('The type must be "%s" or "%s", "%s" given.', self::SYSTEMD, self::SUPERVISORD, \is_string($type) ? $type : get_debug_type($type)));
        }

        $name = self::stringOption($input, 'name') ?? 'messenger-auto-scale';
        if (1 !== preg_match('/^[A-Za-z0-9_.@-]+$/', $name)) {
            throw new InvalidOptionException(\sprintf('The --name option must only contain letters, digits, "_", ".", "@" and "-", "%s" given.', $name));
        }

        $settings = [
            'name' => $name,
            'user' => self::stringOption($input, 'user') ?? self::currentUser(),
            'command' => [self::stringOption($input, 'php') ?? \PHP_BINARY, $this->consolePath, 'messenger-auto-scale:consume', '--no-interaction'],
            'directory' => $this->projectDir,
            'app_env' => self::stringOption($input, 'app-env') ?? $this->environment,
            'stop_timeout' => $this->stopTimeout(),
        ];
        $config = self::SYSTEMD === $type ? self::systemdUnit($settings) : self::supervisordProgram($settings);

        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $file = self::stringOption($input, 'output');
        if (null === $file) {
            $output->write($config, false, OutputInterface::OUTPUT_RAW);
            $errorOutput->writeln(['', ...self::installSteps($type, $name, null)]);

            return Command::SUCCESS;
        }

        if (file_exists($file) && !$input->getOption('force')) {
            throw new InvalidOptionException(\sprintf('The file "%s" already exists: use --force to overwrite it.', $file));
        }
        if (false === @file_put_contents($file, $config)) {
            throw new \RuntimeException(\sprintf('Unable to write the file "%s" (permissions?).', $file));
        }

        $errorOutput->writeln([\sprintf('<info>Configuration written to "%s".</info>', $file), '', ...self::installSteps($type, $name, $file)]);

        return Command::SUCCESS;
    }

    /** The longest stop_deadline of the pools plus a margin, null when a pool waits indefinitely. */
    public function stopTimeout(): ?int
    {
        $longest = 0;
        foreach ($this->poolConfigs as $poolConfig) {
            $stopDeadline = $poolConfig->poolConfig()->stopDeadline();
            if (null === $stopDeadline) {
                return null;
            }
            $longest = max($longest, $stopDeadline);
        }

        return $longest + self::STOP_TIMEOUT_MARGIN;
    }

    /** @param array{name: string, user: ?string, command: list<string>, directory: string, app_env: string, stop_timeout: ?int} $settings */
    private static function systemdUnit(array $settings): string
    {
        $command = implode(' ', array_map(static fn (string $argument): string => self::quote(strtr($argument, ['%' => '%%', '$' => '$$'])), $settings['command']));
        $lines = [
            '# Generated by "messenger-auto-scale:setup systemd": regenerate it when the stop_deadline of the pools change.',
            '[Unit]',
            'Description=Symfony Messenger auto scaling supervisor ('.$settings['name'].')',
            'After=network-online.target',
            'Wants=network-online.target',
            '',
            '[Service]',
            'Type=simple',
        ];
        if (null !== $settings['user']) {
            $lines[] = 'User='.$settings['user'];
        }
        array_push(
            $lines,
            // No quotes: systemd takes the path as is.
            'WorkingDirectory='.strtr($settings['directory'], ['%' => '%%']),
            'Environment='.self::quote('APP_ENV='.strtr($settings['app_env'], ['%' => '%%', '$' => '$$'])),
            'ExecStart='.$command,
            'Restart=always',
            'RestartSec=5',
            '# SIGTERM to the supervisor only: it stops its workers gracefully, then the remaining processes are killed.',
            'KillMode=mixed',
            'KillSignal=SIGTERM',
            null === $settings['stop_timeout']
                ? "# A pool waits indefinitely for its workers (no stop_deadline).\nTimeoutStopSec=infinity"
                : '# The longest stop_deadline of the pools plus '.self::STOP_TIMEOUT_MARGIN." seconds.\nTimeoutStopSec=".$settings['stop_timeout'],
            '',
            '[Install]',
            'WantedBy=multi-user.target',
        );

        return implode("\n", $lines)."\n";
    }

    /** @param array{name: string, user: ?string, command: list<string>, directory: string, app_env: string, stop_timeout: ?int} $settings */
    private static function supervisordProgram(array $settings): string
    {
        // supervisord expands "%(name)s" expressions: escape the "%".
        $command = implode(' ', array_map(static fn (string $argument): string => strtr(self::quote($argument), ['%' => '%%']), $settings['command']));
        $lines = [
            '; Generated by "messenger-auto-scale:setup supervisord": regenerate it when the stop_deadline of the pools change.',
            '[program:'.$settings['name'].']',
            'command='.$command,
            'directory='.strtr($settings['directory'], ['%' => '%%']),
        ];
        if (null !== $settings['user']) {
            $lines[] = 'user='.$settings['user'];
        }
        array_push(
            $lines,
            'environment=APP_ENV="'.strtr($settings['app_env'], ['%' => '%%', '"' => '\\"']).'"',
            '; A single supervisor per host: it starts and scales the workers itself.',
            'numprocs=1',
            'autostart=true',
            'autorestart=true',
            'startsecs=5',
            '; SIGTERM to the supervisor only: it stops its workers gracefully, then the remaining processes are killed.',
            'stopsignal=TERM',
            'stopasgroup=false',
            'killasgroup=true',
            null === $settings['stop_timeout']
                ? "; A pool waits indefinitely for its workers (no stop_deadline): supervisord needs a limit, one day.\nstopwaitsecs=".self::SUPERVISORD_MAX_STOP_WAIT
                : '; The longest stop_deadline of the pools plus '.self::STOP_TIMEOUT_MARGIN." seconds.\nstopwaitsecs=".min($settings['stop_timeout'], self::SUPERVISORD_MAX_STOP_WAIT),
            'redirect_stderr=true',
        );

        return implode("\n", $lines)."\n";
    }

    /** @return list<string> */
    private static function installSteps(string $type, string $name, ?string $file): array
    {
        if (self::SYSTEMD === $type) {
            return [
                '<comment>To install it:</comment>',
                null === $file || !str_starts_with(str_replace('\\', '/', $file), '/etc/systemd/system/')
                    ? \sprintf('  write it to /etc/systemd/system/%s.service (as root), then:', $name)
                    : '  as root:',
                '  systemctl daemon-reload',
                \sprintf('  systemctl enable --now %s', $name),
                \sprintf('  journalctl -u %s -f   # logs', $name),
            ];
        }

        return [
            '<comment>To install it:</comment>',
            null === $file || !str_contains(str_replace('\\', '/', $file), '/etc/supervisor')
                ? \sprintf('  write it to /etc/supervisor/conf.d/%s.conf (as root), then:', $name)
                : '  as root:',
            '  supervisorctl reread',
            '  supervisorctl update',
            \sprintf('  supervisorctl tail -f %s   # logs', $name),
        ];
    }

    /** Quotes an argument containing spaces or special characters (systemd and supervisord parse them alike). */
    private static function quote(string $argument): string
    {
        if ('' !== $argument && 1 === preg_match('#^[A-Za-z0-9_\-.,/:=@+%$]+$#', $argument)) {
            return $argument;
        }

        return '"'.strtr($argument, ['\\' => '\\\\', '"' => '\\"']).'"';
    }

    private static function currentUser(): ?string
    {
        if (\function_exists('posix_geteuid') && \function_exists('posix_getpwuid')) {
            $user = posix_getpwuid(posix_geteuid());
            if (\is_array($user) && '' !== $user['name']) {
                return $user['name'];
            }
        }

        $user = get_current_user();

        return '' !== $user ? $user : null;
    }

    private static function stringOption(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return \is_string($value) && '' !== $value ? $value : null;
    }
}
