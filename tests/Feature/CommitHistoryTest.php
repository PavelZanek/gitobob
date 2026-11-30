<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    $this->repo = sys_get_temp_dir().'/gitobob-test-'.Str::uuid().'/demo';
    File::ensureDirectoryExists($this->repo);
    $this->git = fn (array $args): string => Process::path($this->repo)->run(['git', ...$args])->throw()->output();
    ($this->git)(['init', '-b', 'dev']);
    ($this->git)(['config', 'user.name', 'Test']);
    ($this->git)(['config', 'user.email', 'test@example.org']);
    Storage::disk('local')->put('workspace.path', dirname($this->repo));
});

afterEach(function (): void {
    File::deleteDirectory(dirname($this->repo));
});

it('pages a pinned branch history and opens the first changed file without a remote', function (): void {
    $url = '/repository/history?repo=demo';
    $this->get($url)->assertOk()->assertSee('No commits on this page.');
    foreach (['a.txt', 'z.txt'] as $name) {
        file_put_contents($this->repo.'/'.$name, $name."\n");
    }
    ($this->git)(['add', '.']);
    ($this->git)(['commit', '-m', 'Initial pair']);
    $root = trim(($this->git)(['rev-parse', 'HEAD']));
    for ($i = 1; $i <= 30; $i++) {
        ($this->git)(['commit', '--allow-empty', '-m', 'Revision '.$i]);
    }
    $tip = $this->get($url)->assertSee('Load older commits')->assertDontSee('Initial pair')->viewData('tip');
    ($this->git)(['commit', '--allow-empty', '-m', 'Later change']);
    $this->get($url.'&tip='.$tip.'&page=2')->assertSee('Initial pair')->assertDontSee('Revision 1')->assertSee('Newer commits');
    $this->get($url.'&commit='.$root)->assertSee('+a.txt')->assertDontSee('+z.txt');
    $this->get($url.'&commit='.$root.'&file='.hash('sha256', 'z.txt'))->assertSee('+z.txt')->assertDontSee('+a.txt');
    $this->get($url.'&commit='.$tip)->assertSee('No files changed');
    $this->get($url.'&commit='.str_repeat('f', 40))->assertNotFound();
    $this->get($url.'&path=../outside')->assertNotFound();
});

it('follows the actual historical pathname across a rename and a page boundary', function (): void {
    $old = 'z [draft].md';
    $new = '-released [1].md';
    file_put_contents($this->repo.'/'.$old, "Original draft\n");
    file_put_contents($this->repo.'/a.txt', "Other file\n");
    ($this->git)(['add', '.']);
    ($this->git)(['commit', '-m', 'Original pair']);
    ($this->git)(['mv', '--', $old, $new]);
    ($this->git)(['commit', '-m', 'Rename document']);
    for ($i = 1; $i <= 29; $i++) {
        file_put_contents($this->repo.'/'.$new, 'Edit '.$i."\n", FILE_APPEND);
        ($this->git)(['commit', '-am', 'Update '.$i]);
    }
    $url = '/repository/history?repo=demo&path='.rawurlencode($new);
    $this->get($url)->assertSee('Rename document')->assertSee('Load older commits')->assertDontSee('Original pair');
    $page = $this->get($url.'&page=2')->assertSee('Original pair');
    $entry = $page->viewData('commits')[0];
    expect($entry['path'])->toBe($old);
    $file = hash('sha256', $old);
    $page->assertSee('file='.$file);
    $this->get($url.'&commit='.$entry['oid'].'&file='.$file)->assertSee('+Original draft')->assertDontSee('+Other file');
});

it('links directly to the partial commit after HEAD moves', function (): void {
    file_put_contents($this->repo.'/notes', "Approved\n");
    ($this->git)(['add', '.']);
    file_put_contents($this->repo.'/notes', "Approved\nUnpublished\n");
    $review = '/repository/commit?repo=demo';
    $version = $this->get($review)->viewData('version');
    $this->post($review, ['version' => $version, 'message' => 'Approve review'])->assertSessionHas('notice', 'Local commit created.');
    $created = trim(($this->git)(['rev-parse', 'HEAD']));
    ($this->git)(['commit', '--allow-empty', '-m', 'Another commit']);
    $this->get('/repository?repo=demo')->assertSee('View commit')->assertSee('commit='.$created)->assertSee('+Unpublished');
    $this->get('/repository/history?repo=demo&commit='.$created)->assertSee('Approve review')->assertSee('+Approved')->assertDontSee('Unpublished');
});

it('merges clean repositories by commit time and opens their diffs in the selected week', function (): void {
    $workspace = dirname($this->repo);
    $commitAt = function (string $repo, string $time, string $subject): void {
        $env = ['GIT_COMMITTER_DATE' => $time, 'GIT_AUTHOR_DATE' => '2020-01-01T12:00:00Z'];
        file_put_contents($repo.'/changes.txt', $subject."\n", FILE_APPEND);
        Process::path($repo)->run(['git', 'add', 'changes.txt'])->throw();
        Process::path($repo)->env($env)->run(['git', '-c', 'user.email=a@example.org', '-c', 'user.name=Tester', 'commit', '-m', $subject])->throw();
    };
    $second = $workspace.'/nested/second';
    File::ensureDirectoryExists($second);
    Process::path($second)->run(['git', 'init', '-b', 'dev'])->throw();
    $commitAt($this->repo, '2025-01-01T23:59:59Z', 'Outside the week');
    $commitAt($this->repo, '2025-01-02T00:00:00Z', 'First in range');
    $commitAt($second, '2025-01-06T14:30:00Z', 'Other project');
    $commitAt($this->repo, '2025-01-08T23:59:59Z', 'Last in range');
    $url = '/workspace/history?ending=2025-01-08';
    $response = $this->get($url)->assertOk()->assertSee('nested/second')
        ->assertSeeInOrder(['Last in range', 'Other project', 'First in range'])->assertDontSee('Outside the week');
    $entry = $response->viewData('entries')[1];
    $this->get(route('repository.history', ['repo' => $entry['repo'], 'commit' => $entry['oid'], 'workspace_ending' => '2025-01-08', 'workspace_page' => 1]))
        ->assertSee('+Other project')->assertSee('Back to workspace history')->assertSee('ending=2025-01-08');
    $this->get('/workspace/history?ending=2025-01-01')->assertSee('Outside the week')->assertDontSee('First in range');
    $this->get('/workspace/history?ending=2024-01-01')->assertSee('No commits in this period.');
    $this->get('/workspace/history?ending=invalid')->assertSessionHasErrors('ending');
    $this->get('http://external.test/workspace/history')->assertForbidden();
});

it('keeps older workspace commits on their own page and skips repositories without commits', function (): void {
    $empty = dirname($this->repo).'/empty';
    File::ensureDirectoryExists($empty);
    Process::path($empty)->run(['git', 'init', '-b', 'dev'])->throw();
    $this->get('/workspace/history')->assertOk()->assertSee('No commits in this period.');
    for ($i = 0; $i < 31; $i++) {
        Process::path($this->repo)->env(['GIT_COMMITTER_DATE' => sprintf('2024-09-10T00:%02d:00Z', $i)])
            ->run(['git', 'commit', '--allow-empty', '-m', sprintf('Example %02d', $i)])->throw();
    }
    $week = '/workspace/history?ending=2024-09-10';
    $this->get($week)->assertSee('Example 30')->assertDontSee('Example 00')->assertSee('Load older commits');
    $this->get($week.'&page=2')->assertSee('Example 00')->assertDontSee('Example 01')->assertSee('workspace_page=2');
});
