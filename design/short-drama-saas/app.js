(function () {
  'use strict';

  const views = Array.from(document.querySelectorAll('.view'));
  const navItems = Array.from(document.querySelectorAll('.nav-item[data-view]'));
  const pageTitle = document.getElementById('pageTitle');
  const titles = {
    dashboard: '工作台',
    create: '一键创作',
    projects: '项目中心',
    project: '项目详情',
    library: '成片库',
    tenants: '代理商 / 租户',
    billing: '计费与配额',
    models: '模型与供应商',
    review: '内容审核',
    jobs: '任务监控'
  };

  function showView(id) {
    views.forEach((view) => view.classList.toggle('active', view.id === 'view-' + id));
    navItems.forEach((item) => item.classList.toggle('active', item.dataset.view === id));
    if (pageTitle) pageTitle.textContent = titles[id] || '工作台';
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  navItems.forEach((item) => {
    item.addEventListener('click', () => showView(item.dataset.view));
  });

  document.querySelectorAll('[data-view-jump]').forEach((button) => {
    button.addEventListener('click', () => showView(button.dataset.viewJump));
  });

  document.querySelectorAll('[data-action="create"]').forEach((button) => {
    button.addEventListener('click', () => showView('create'));
  });

  document.querySelectorAll('[data-action="project"]').forEach((button) => {
    button.addEventListener('click', () => showView('project'));
  });

  // Toast
  let toastTimer = null;
  const toastEl = document.getElementById('toast');
  function toast(message) {
    if (!toastEl || !message) return;
    toastEl.textContent = message;
    toastEl.classList.add('show');
    window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(() => toastEl.classList.remove('show'), 2400);
  }

  document.addEventListener('click', (event) => {
    const target = event.target.closest('[data-toast]');
    if (target) toast(target.dataset.toast);
  });

  // Tenant switcher
  const tenantSwitch = document.getElementById('tenantSwitch');
  const tenantName = tenantSwitch ? tenantSwitch.querySelector('.tenant-copy strong') : null;
  if (tenantSwitch) {
    tenantSwitch.addEventListener('click', (event) => {
      const option = event.target.closest('.tenant-option');
      if (option) {
        event.stopPropagation();
        tenantSwitch.querySelectorAll('.tenant-option').forEach((item) => item.classList.remove('active'));
        option.classList.add('active');
        if (tenantName) tenantName.textContent = option.querySelector('strong').textContent;
        tenantSwitch.classList.remove('open');
        toast('已切换工作空间：' + option.querySelector('strong').textContent);
        return;
      }
      tenantSwitch.classList.toggle('open');
    });
    document.addEventListener('click', (event) => {
      if (!tenantSwitch.contains(event.target)) tenantSwitch.classList.remove('open');
    });
  }

  // Case modal
  const caseModal = document.getElementById('caseModal');
  const caseItems = caseModal ? Array.from(caseModal.querySelectorAll('.case-item')) : [];
  const caseProgress = document.getElementById('caseProgress');
  const caseStatus = document.getElementById('caseStatus');
  const playCaseButton = document.getElementById('playCase');
  let caseTimer = null;

  function setCaseState(finished) {
    if (!caseModal) return;
    caseItems.forEach((item) => item.classList.toggle('visible', finished));
    if (caseProgress) caseProgress.style.width = finished ? '100%' : '0%';
    if (caseStatus) caseStatus.textContent = finished ? '已完成 · 18:32' : '生成中 · 0%';
  }

  function openCase() {
    if (!caseModal) return;
    window.clearInterval(caseTimer);
    setCaseState(true);
    caseModal.classList.add('open');
    caseModal.setAttribute('aria-hidden', 'false');
  }

  function closeCase() {
    if (!caseModal) return;
    caseModal.classList.remove('open');
    caseModal.setAttribute('aria-hidden', 'true');
    window.clearInterval(caseTimer);
    setCaseState(true);
  }

  document.querySelectorAll('[data-action="case"]').forEach((button) => {
    button.addEventListener('click', openCase);
  });

  document.querySelectorAll('[data-close]').forEach((button) => {
    button.addEventListener('click', closeCase);
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && caseModal && caseModal.classList.contains('open')) closeCase();
  });

  if (playCaseButton) {
    playCaseButton.addEventListener('click', () => {
      window.clearInterval(caseTimer);
      setCaseState(false);
      let index = 0;
      caseTimer = window.setInterval(() => {
        if (index < caseItems.length) {
          caseItems[index].classList.add('visible');
          index += 1;
          const percent = Math.round((index / caseItems.length) * 100);
          if (caseProgress) caseProgress.style.width = percent + '%';
          if (caseStatus) caseStatus.textContent = '生成中 · ' + percent + '%';
        } else {
          window.clearInterval(caseTimer);
          if (caseStatus) caseStatus.textContent = '已完成 · 18:32';
          toast('案例流程播放完成：6 集 / 72 镜头 / 18:32。');
        }
      }, 620);
    });
  }

  // Wizard
  let wizardStep = 1;
  const wizardPanels = Array.from(document.querySelectorAll('.wizard-panel'));
  const wizardSteps = Array.from(document.querySelectorAll('.stepper .step'));
  const wizardBack = document.getElementById('wizardBack');
  const wizardNext = document.getElementById('wizardNext');
  const wizardHint = document.getElementById('wizardHint');
  const wizardNextIcon = '<svg class="icon"><use href="#i-arrow"></use></svg>';

  function renderWizard() {
    wizardPanels.forEach((panel, index) => panel.classList.toggle('active', index + 1 === wizardStep));
    wizardSteps.forEach((step) => {
      const value = Number(step.dataset.step);
      step.classList.toggle('active', value === wizardStep);
      step.classList.toggle('done', value < wizardStep);
    });
    if (wizardBack) wizardBack.disabled = wizardStep === 1;
    if (wizardHint) wizardHint.textContent = '第 ' + wizardStep + ' 步，共 3 步';
    if (wizardNext) {
      wizardNext.innerHTML = wizardStep === 3 ? '开始生成' + wizardNextIcon : '下一步' + wizardNextIcon;
    }
  }

  document.querySelectorAll('.stepper .step').forEach((step) => {
    step.addEventListener('click', () => {
      wizardStep = Math.min(3, Math.max(1, Number(step.dataset.step)));
      renderWizard();
    });
  });

  if (wizardNext) {
    wizardNext.addEventListener('click', () => {
      if (wizardStep < 3) {
        wizardStep += 1;
        renderWizard();
        return;
      }
      startGeneration();
    });
  }

  if (wizardBack) {
    wizardBack.addEventListener('click', () => {
      wizardStep = Math.max(1, wizardStep - 1);
      renderWizard();
    });
  }

  function fillSample() {
    const title = document.getElementById('dramaTitle');
    const story = document.getElementById('dramaStory');
    if (title) title.value = '逆袭吧，实习生';
    if (story) {
      story.value = '实习生林夏在星海集团实习的第三天，被陈总监当众否定了方案。她躲到天台，遇到神秘学长周屿。周屿递给她一张空白名片，说：“想赢，就别按他们的规则来。”三个月后，林夏站在发布会台上，面对所有曾轻视她的人。';
    }
    toast('已填入案例《逆袭吧，实习生》，可以直接点“下一步”。');
  }

  const fillButton = document.getElementById('fillSample');
  if (fillButton) fillButton.addEventListener('click', fillSample);

  // Project pipeline animation
  const projectStatus = document.getElementById('projectStatus');
  const pipelineStages = Array.from(document.querySelectorAll('#projectPipeline .stage'));
  let pipelineTimer = null;

  function startGeneration() {
    showView('project');
    if (projectStatus) projectStatus.textContent = '生成中';
    toast('已创建生成任务，平台正在自动跑完整条流水线。');
    runPipeline();
  }

  function runPipeline() {
    if (!pipelineStages.length) return;
    window.clearInterval(pipelineTimer);
    pipelineStages.forEach((stage) => {
      stage.classList.remove('done', 'current');
    });
    let index = 0;
    pipelineStages[0].classList.add('current');
    pipelineTimer = window.setInterval(() => {
      if (index > 0) {
        pipelineStages[index - 1].classList.remove('current');
        pipelineStages[index - 1].classList.add('done');
      }
      if (index < pipelineStages.length) {
        pipelineStages[index].classList.add('current');
        index += 1;
      } else {
        window.clearInterval(pipelineTimer);
        if (projectStatus) projectStatus.textContent = '已完成';
        toast('生成完成：6 集 / 72 镜头 / 18:32，成片已进入审核。');
      }
    }, 720);
  }

  // Preview play
  const previewScreen = document.getElementById('previewScreen');
  const previewPlay = document.getElementById('previewPlay');
  if (previewPlay && previewScreen) {
    previewPlay.addEventListener('click', () => {
      const playing = previewScreen.classList.toggle('playing');
      previewPlay.innerHTML = playing
        ? '<span style="font-size:18px;font-weight:800;letter-spacing:-2px">Ⅱ</span>'
        : '<svg class="icon"><use href="#i-play"></use></svg>';
      toast(playing ? '正在播放案例成片（模拟）。' : '已暂停。');
    });
  }

  // Tabs
  document.querySelectorAll('[data-tabs]').forEach((tabs) => {
    const card = tabs.closest('.shots-card');
    tabs.querySelectorAll('.tab').forEach((tab) => {
      tab.addEventListener('click', () => {
        tabs.querySelectorAll('.tab').forEach((item) => item.classList.remove('active'));
        tab.classList.add('active');
        if (!card) return;
        card.querySelectorAll('.tab-panel').forEach((panel) => {
          panel.classList.toggle('active', panel.dataset.panel === tab.dataset.tab);
        });
      });
    });
  });

  // Project rows
  document.querySelectorAll('[data-project]').forEach((row) => {
    row.addEventListener('click', (event) => {
      if (event.target.closest('button')) return;
      showView('project');
      toast('已打开项目详情（演示）。');
    });
  });

  // Initial state
  renderWizard();
  setCaseState(true);
})();
