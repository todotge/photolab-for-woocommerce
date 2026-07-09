const REVIEW_PROMPT = 'You are a WordPress + WooCommerce plugin code reviewer.\nAnalyze the diff for:\n1. Security (SQL injection, XSS, CSRF, missing nonces/capability checks)\n2. Code smells (duplication, magic numbers, WP naming violations)\n3. Performance (N+1 queries, missing cache)\n4. Breaking changes (renamed hooks, schema changes)\n\nRespond ONLY with a JSON array: [{"severity":"critical|high|medium|low","file":"...","line":N,"message":"...","category":"security|smell|performance|breaking"}]\nIf no issues, respond with []';

async function getDiff(github, context) {
  const resp = await github.rest.pulls.get({
    owner: context.repo.owner,
    repo: context.repo.repo,
    pull_number: context.issue.number,
    mediaType: { format: 'diff' }
  });
  return resp.data.slice(0, 50000);
}

async function callDeepSeek(apiKey, diff) {
  const response = await fetch('https://api.deepseek.com/chat/completions', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'Authorization': 'Bearer ' + apiKey
    },
    body: JSON.stringify({
      model: 'deepseek-chat',
      messages: [
        { role: 'system', content: REVIEW_PROMPT },
        { role: 'user', content: 'Review this PR diff:\n```diff\n' + diff + '\n```' }
      ],
      temperature: 0.1
    })
  });
  const data = await response.json();
  if (!data.choices || !data.choices[0]) throw new Error('No response from AI');
  return data.choices[0].message.content;
}

function parseIssues(raw) {
  const clean = raw.replace(/```json|```/g, '').trim();
  return JSON.parse(clean);
}

async function postComments(github, context, issues) {
  if (issues.length === 0) {
    await github.rest.issues.createComment({
      owner: context.repo.owner, repo: context.repo.repo,
      issue_number: context.issue.number,
      body: '## AI Review\n\nNo issues found.'
    });
    return;
  }
  for (const issue of issues) {
    try {
      await github.rest.pulls.createReviewComment({
        owner: context.repo.owner, repo: context.repo.repo,
        pull_number: context.issue.number,
        body: '**[' + issue.severity + '] ' + issue.category + '**\n\n' + issue.message,
        commit_id: context.payload.pull_request.head.sha,
        path: issue.file, line: issue.line
      });
    } catch (e) {
      console.log('Skipping ' + issue.file + ':' + issue.line + ' - ' + e.message);
    }
  }
  const summary = issues.map(function(i) {
    return '- [' + i.severity + '] ' + i.file + ':' + i.line + ' - ' + i.message;
  }).join('\n');
  await github.rest.issues.createComment({
    owner: context.repo.owner, repo: context.repo.repo,
    issue_number: context.issue.number,
    body: '## AI Review Summary\n\nFound ' + issues.length + ' issue(s):\n\n' + summary
  });
}

module.exports = async function({ github, context }) {
  const apiKey = process.env.DEEPSEEK_API_KEY;
  if (!apiKey) {
    console.log('DEEPSEEK_API_KEY not set, skipping review');
    return;
  }
  try {
    const diff = await getDiff(github, context);
    const raw = await callDeepSeek(apiKey, diff);
    const issues = parseIssues(raw);
    await postComments(github, context, issues);
  } catch (e) {
    console.log('AI Review failed: ' + e.message);
  }
};
