<template>
  <view class="page" :class="{ 'batch-summary-step':batchIndex>0 && (stage===2 || stage===4), 'batch-flow':batchIndex>0, 'talent-flow': isTalentTask || (preferTalent && !scenarioOptions.length) }">
    <view class="subnav" :style="{paddingTop:publisherInset+'px'}">
      <view class="subnav-back" @click="leavePublisher">‹</view>
      <text class="subnav-title">{{ editingTaskId ? '编辑任务' : stage === 0 ? (batchIndex ? '账号条件' : isTalentTask ? '发布达人任务' : '发布普通任务') : stages[stage] }}</text>
      <view class="subnav-right" />
    </view>
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_task_publish" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 200rpx; border-radius: 24rpx; margin: 24rpx 28rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 28rpx;" />
    </view>
    <template v-else>
    <view v-if="accessChecking" class="gate-card list-state">
      <view class="loading-line" /><view class="loading-line short" /><view class="loading-line" />
      <text class="state-copy">正在确认任务发布权限</text>
    </view>
    <view v-else-if="!accessGranted" class="gate-card list-state error-state">
      <text class="state-icon">限</text><text class="state-title">无法进入任务发布中心</text><text class="state-copy">{{ accessDeniedReason }}</text>
      <button class="refresh-button" @click="leavePublisher">返回我的</button>
    </view>
    <template v-else>


    <view v-if="sessionWorking" class="login-card list-state">
      <view class="loading-line" /><view class="loading-line short" />
      <text class="state-copy">正在连接发布身份</text>
    </view>
    <view v-else-if="sessionError" class="login-card list-state error-state">
      <text class="state-icon">!</text><text class="state-title">发布身份连接失败</text><text class="state-copy">{{ sessionError }}</text>
      <button class="refresh-button" @click="retryPublisherSession">重新进入</button>
    </view>

    <template v-else-if="publisherToken">
      <view v-if="batchIndex && (stage===2 || stage===4)" class="batch-brief">
        <image class="brief-art" :src="coverImageUrl || '/static/task-v2/note.jpg'" mode="aspectFill" />
        <view><text class="brief-title">{{ title || '未填写任务标题' }}</text><text>{{ platformNames[batchIndex] }} · {{ optionLabel(taskTypeOptions,taskType) }}</text></view>
      </view>
      <view v-else class="publisher-banner">
        <view class="publisher-copy">
          <text class="publisher-caption">{{ publisherName }} · 已验证</text>
          <text class="publisher-heading">{{ batchIndex ? platformNames[batchIndex]+'任务' : isTalentTask ? '达人专属任务' : '普通校园任务' }}</text>
          <text class="publisher-tip" v-if="isTalentPublisher">当前仅有达人发布权限。发布普通任务需联系平台管理员开通任务发布权限。</text>
          <text class="publisher-tip" v-else-if="auth.user?.can_publish_talent_tasks">已开通两种权限，可在第一步选择普通或达人任务。</text>
          <text class="publisher-tip" v-else>选择任务类型，填写要求和奖励后预览发布。</text>
        </view>
        <image class="publisher-art" :src="coverImageUrl || (isTalentTask ? '/static/task-v2/medal.jpg' : '/static/task-v2/reader.jpg')" mode="aspectFill" />
      </view>
      <view v-if="editingTaskId" class="edit-strip"><text>正在编辑：{{ editingTaskTitle }}</text><text>保存后生成新的任务版本快照，线上已发布版本不被覆盖。</text></view>
      <scroll-view class="stepper" scroll-x :show-scrollbar="false"><view class="stepper-inner"><view v-for="(item,index) in stages" :key="item" :class="['stage', {active:index===stage, done:index<stage}]" @click="jumpStage(index)"><text class="stage-index">{{ index < stage ? '✓' : index + 1 }}</text><text>{{ item }}</text></view></view></scroll-view>

      <view v-if="stage<=2 && !(batchIndex && stage===2) && pools.length" class="budget-strip">
        <view><text class="bs-label">预计锁定预算</text><text class="bs-value">{{ budgetText }}</text></view>
        <view><text class="bs-label">{{ rewardType==='points' ? '积分' : '余额' }}预算池可用</text><text :class="['bs-pool',{bad:!matchingPool}]">{{ matchingPool ? poolAmountText(matchingPool.available_amount) : '额度不足' }}</text></view>
      </view>
      <view v-if="draftRestored && !editingTaskId && stage===0" class="draft-strip"><text>已恢复上次未提交的草稿</text><text @click="clearDraft">清除</text></view>
      <view v-if="stageError" class="stage-error">{{ stageError }}</view>

      <view v-if="stage===0">
        <view class="card">
          <text class="card-title">领取方式</text>
          <view class="inline-choices claim-modes">
            <view :class="['inline-choice',{active:!batchIndex}]" @click="batchIndex=0"><text>普通单份</text><text class="mode-hint">按用户领取，无需选择平台账号</text></view>
            <view :class="['inline-choice',{active:batchIndex>0}]" @click="batchIndex=batchIndex||1"><text>单人多账号</text><text class="mode-hint">一个平台账号一份，独立审核与结算</text></view>
          </view>
          <view v-if="batchIndex">
            <text class="field-label">任务平台</text>
            <view class="inline-choices platform-grid">
              <text v-for="(name,i) in platformNames.slice(1)" :key="name" :class="['inline-choice',{active:batchIndex===i+1}]" @click="batchIndex=i+1">{{ name.replace('多账号','') }}</text>
            </view>
            <view class="field-grid two">
              <view><text class="field-label">每人每周期上限</text><input class="input compact" type="number" v-model="batchLimit" placeholder="1–100 份"/></view>
              <view><text class="field-label">最低粉丝数</text><input class="input compact" type="number" v-model="batchFollowers" placeholder="0 表示不限"/></view>
            </view>
            <view class="risk-note">每个已审核账号领取一份，占用一组独立素材。按账号交单、审核和发奖，发布前须选择素材包。</view>
          </view>

        </view>
        <view class="card">
          <text class="card-title">选择任务类型</text>
          <view class="type-grid">
            <view v-for="item in availableScenarioOptions" :key="item.value" :class="['type-cell',{active:scenario===item.value}]" @click="selectScenario(item.value)">
              <view class="type-icon"><text>{{ item.talent_only ? '★' : '✓' }}</text></view>
              <text class="type-name">{{ item.label }}</text><text class="type-scope">{{ item.talent_only ? "达人" : "普通" }}</text>
            </view>
          </view>
          <text v-if="!availableScenarioOptions.length" class="field-help">暂无可用任务类型，请联系平台工作人员在后台配置。</text>
          <text v-else-if="selectedScenarioTip" class="field-help">{{ selectedScenarioTip }}</text>
        </view>

        <view class="card">
          <text class="card-title">基础信息</text>
          <text class="field-label">任务标题</text>
          <input v-model="title" :class="['input',{invalid:fieldErrors.title}]" maxlength="80" placeholder="一句话说清需求，如：西门取 2 个快递送到 3 舍" />
          <text v-if="fieldErrors.title" class="field-error">{{ fieldErrors.title }}</text>
          <text class="char-count">{{ title.length }}/80</text>
          <text class="field-label">任务说明</text>
          <textarea v-model="description" :class="['textarea',{invalid:fieldErrors.description}]" maxlength="2000" placeholder="详细描述任务要求、取件码、送达位置、注意事项…" />
          <text v-if="fieldErrors.description" class="field-error">{{ fieldErrors.description }}</text>
          <text class="field-label">添加图片</text>
          <view v-if="coverImageUrl" class="cover-preview">
            <image :src="coverImageUrl" mode="aspectFill" />
            <text class="cover-remove" @click="coverWorking || (coverImageUrl='')">移除</text>
          </view>
          <input v-model="coverImageUrl" class="input" :class="{invalid:fieldErrors.cover}" :disabled="coverWorking" placeholder="也可以直接填写 HTTPS 图片链接" />
          <text v-if="fieldErrors.cover" class="field-error">{{ fieldErrors.cover }}</text>
          <view class="media-actions">
            <button class="media-button primary" :disabled="coverWorking" :loading="coverAction==='upload'" @click="uploadCover">本地上传</button>
            <button class="media-button" :disabled="coverWorking || !validCoverUrl(coverImageUrl)" :loading="coverAction==='import'" @click="rehostCover">链接转存</button>
          </view>
          <text class="media-hint">本地上传和链接转存会保存到后台当前启用的本地、腾讯云 COS 或七牛云 Kodo；直接链接依赖原网站可用性。</text>
          <text class="field-label">项目名称（选填）</text>
          <input v-model="projectName" class="input" maxlength="80" placeholder="用于后台归档" />
          <text class="field-label">任务标签（选填）</text>
          <view class="choice-row">
            <view v-for="item in tagOptions" :key="item" :class="['choice-chip',{active:selectedTags.includes(item)}]" @click="toggleTag(item)"><text>{{ item }}</text></view>
          </view>
          <text class="field-help">仅从后台配置的标签中选择，最多 10 个；当前已选 {{ selectedTags.length }} 个。</text>
          <text v-if="!tagOptions.length" class="field-help">暂无可用标签，可在后台“任务发布配置”中添加。</text>
          <text class="field-label">任务分类</text>
          <view class="choice-row">
            <view v-for="item in categoryOptions" :key="item.value" :class="['choice-chip',{active:category===item.value}]" @click="category=item.value"><text>{{ item.label }}</text></view>
          </view>
          <view v-if="isTalentTask">
            <template v-if="talentCategories.length">
            <text class="field-label">达人任务类目</text>
            <view class="choice-row">
              <view v-for="item in talentCategories" :key="item.code" :class="['choice-chip',{active:talentCategoryCode===item.code}]" @click="talentCategoryCode=talentCategoryCode===item.code?'':item.code"><text>{{ item.name }}</text></view>
            </view>
            <text v-if="fieldErrors.talent_category" class="field-error">{{ fieldErrors.talent_category }}</text>
            </template>
            <text v-else class="field-help">暂无达人任务类目，请在后台“达人合作 → 任务类目”中添加。</text>
            <text class="field-label">最低参与等级（选填）</text>
            <view class="choice-row">
              <view :class="['choice-chip',{active:minLevelCode===''}]" @click="minLevelCode=''"><text>不限</text></view>
              <view v-for="item in talentLevels" :key="item.code" :class="['choice-chip',{active:minLevelCode===item.code}]" @click="minLevelCode=item.code"><text>{{ item.code.replace('L','Lv.') }}</text></view>
            </view>
          </view>
          <text class="field-label">适用设备</text>
          <view class="inline-choices">
            <text v-for="item in deviceOptions" :key="item.value" :class="['inline-choice',{active:device===item.value}]" @click="device=item.value">{{ item.label }}</text>
          </view>
        </view>
      </view>

      <view v-else-if="stage===1" class="card">
        <text class="card-title">领取、完成与审核时限</text>
        <text class="section-copy">三个时间分别控制“还能否领取”“领取后多久完成”“提交后多久必须审核”。</text>
        <view class="field-grid"><view><text class="field-label">可领取天数</text><input v-model.number="claimDays" class="input compact" type="number" /></view><view><text class="field-label">领取后完成</text><input v-model.number="completionHours" class="input compact" type="number" /></view><view><text class="field-label">审核期限</text><input v-model.number="reviewHours" class="input compact" type="number" /></view><view><text class="field-label">最多提交次数</text><input v-model.number="submissionLimit" class="input compact" type="number" /></view></view>
        <text v-if="fieldErrors.limits" class="field-error">{{ fieldErrors.limits }}</text>
        <text class="field-label">{{ batchIndex?'账号领取周期':'每人可领取频率' }}</text><view class="choice-row"><view v-for="item in taskTypeOptions" :key="item.value" :class="['choice-chip small',{active:taskType===item.value}]" @click="taskType=item.value"><text>{{ item.label }}</text><small>{{ item.tip }}</small></view></view>
        <view class="rule-note"><text>规则说明</text><text>未领取：不占奖励；领取成功：立即预留对应奖励；超时未提交：释放奖励名额；审核通过：奖励发放；审核驳回：可在剩余次数内重交。</text></view>
      </view>

      <view v-else-if="stage===2" class="card budget-edit">
        <text class="card-title">奖励与预算预留</text>
        <text class="section-copy">发布时从平台预算池预留奖励，接单人无需支付押金。</text>
        <text class="field-label">奖励类型</text><view class="inline-choices"><text :class="['inline-choice',{active:rewardType==='points'}]" @click="changeRewardType('points')">积分奖励</text><text :class="['inline-choice',{active:rewardType==='wallet_balance'}]" @click="changeRewardType('wallet_balance')">余额奖励</text></view>
        <view class="field-grid two"><view><text class="field-label">{{ batchIndex?'每份':'每人' }}奖励{{ rewardType==='points'?'积分':'金额（元）' }}</text><input v-model.number="rewardUnit" class="input compact" type="digit" /></view><view><text class="field-label">奖励名额</text><input v-model.number="quota" class="input compact" type="number" /></view></view>
        <view class="budget-summary"><view><text class="budget-label">预计锁定预算</text><text class="budget-value">{{ budgetText }}</text></view><view><text class="budget-label">平台发布服务费</text><text class="budget-free">{{ publishChargeText }}</text></view></view>
        <text v-if="fieldErrors.budget" class="field-error">{{ fieldErrors.budget }}</text>
        <view v-if="batchIndex" class="risk-note">{{ rewardDisplay }} × {{ quota }} 份 · 需 {{ quota }} 组素材</view>
        <view class="pool-card budget-pool"><text class="pool-title">{{ matchingPool?.name || '预算池校验' }}</text>
          <template v-if="batchIndex && matchingPool">
            <view class="brief-row">当前可用<text>{{ poolAmountText(matchingPool.available_amount) }}</text></view>
            <view class="brief-row">预计锁定 · {{ rewardDisplay }} × {{ quota }}<text>{{ budgetText }}</text></view>
            <view class="brief-row remaining">锁定后剩余 <text>{{ poolAmountText(matchingPool.available_amount-requiredBudget) }}</text></view>
          </template><text v-else-if="matchingPool" class="pool-ok">✓ {{ matchingPool.name }} 可用 {{ poolAmountText(matchingPool.available_amount) }}</text><text v-else class="pool-error">未找到足额的{{ rewardType==='points'?'积分':'余额' }}预算池</text><button class="refresh-button" @click="loadPools">重新校验</button></view>
        <view class="risk-note">余额单人奖励或总预算超过后台阈值时，会自动进入财务二次复核；提交人不能审核自己的高风险发布。</view>
      </view>

      <view v-else-if="stage===3" class="card">
        <text class="card-title">做单步骤与验收材料</text>
        <text v-if="fieldErrors.steps" class="field-error">{{ fieldErrors.steps }}</text>
        <text class="section-copy">每一步明确动作和证据类型。网址、二维码或复制内容建议放在第一步。</text>
        <view v-for="(item,index) in steps" :key="item.id" class="step-editor">
          <view class="step-editor-head"><text>第 {{ index+1 }} 步</text><text v-if="steps.length>1" class="delete-link" @click="removeStep(index)">删除</text></view>
          <input v-model="item.title" class="input" maxlength="100" placeholder="步骤标题" />
          <textarea v-model="item.description" class="textarea short" maxlength="1000" placeholder="操作说明和审核标准" />
          <picker :range="inputTypeOptions" range-key="label" @change="item.input_type=inputTypeOptions[Number($event.detail.value)].value"><view class="picker-field">提交材料：{{ optionLabel(inputTypeOptions,item.input_type) }}<text>›</text></view></picker>
          <input v-model="item.link_url" class="input" maxlength="2048" :placeholder="item.input_type==='link'?'HTTPS 访问链接（必填）':'参考链接（选填），例如活动说明或教程'" />
          <input v-if="item.input_type==='link'" v-model="item.copy_text" class="input" placeholder="需要复制的内容（选填）" />
          <text class="field-label">案例图片（选填）</text>
          <view class="step-media-row"><input v-model="item.example_image_url" class="input" maxlength="2048" placeholder="上传或填写图片 URL" /><button class="step-upload" :disabled="Boolean(stepMediaWorking[item.id])" @click="uploadStepImage(item)">{{ stepMediaWorking[item.id]==='image'?'上传中…':'上传图片' }}</button></view>
          <image v-if="item.example_image_url" class="step-case-image" :src="item.example_image_url" mode="widthFix" @click="previewStepImage(item.example_image_url)" />
          <text class="field-label">案例视频（选填）</text>
          <view class="step-media-row"><input v-model="item.example_video_url" class="input" maxlength="2048" placeholder="上传或填写 MP4/MOV/WebM 视频 URL" /><button class="step-upload" :disabled="Boolean(stepMediaWorking[item.id])" @click="uploadStepVideo(item)">{{ stepMediaWorking[item.id]==='video'?'上传中…':'上传视频' }}</button></view>
          <video v-if="item.example_video_url" class="step-case-video" :src="item.example_video_url" controls :show-center-play-btn="true" object-fit="contain" />
          <text class="field-help">视频支持本地上传或直接视频文件地址，单个不超过 100MB；第三方视频网页请填在参考链接。</text>
          <view class="required-row" @click="item.required=!item.required"><text :class="['check',{checked:item.required}]">✓</text><text>设为必做步骤</text></view>
        </view>
        <button class="add-step" @click="addStep">＋ 添加步骤</button>
      </view>

      <view v-else class="card">
        <text class="card-title">发布前确认</text>
        <text class="section-copy">保存后生成不可变任务版本；发布时再次锁定预算并执行风险复核。</text>
        <view class="review-card" v-if="!batchIndex"><text class="review-title">{{ title || '未填写任务标题' }}</text><text class="review-copy">{{ optionLabel(availableScenarioOptions,scenario) }} · {{ optionLabel(categoryOptions,category) }} · {{ optionLabel(taskTypeOptions,taskType) }}</text><view class="review-metrics"><view><strong>{{ rewardDisplay }}</strong><small>{{ batchIndex?'每份':'单人' }}奖励</small></view><view><strong>{{ quota }}</strong><small>奖励名额</small></view><view><strong>{{ completionHours }}小时</strong><small>完成期限</small></view><view><strong>{{ steps.length }}</strong><small>验收步骤</small></view></view></view>
        <view class="pool-card confirm-fields review-card" v-if="batchIndex">
          <view class="brief-row" @click="stage=0">领取方式<text>{{ platformNames[batchIndex] }}多账号 ›</text></view>
          <view class="brief-row" @click="stage=0">账号要求<text>已审核 · 最低 {{ batchFollowers || 0 }} 粉丝</text></view>
          <view class="brief-row" @click="stage=0">每人每周期<text>最多 {{ batchLimit }} 份</text></view>
          <view class="brief-row">素材包<text>{{ selectedBatch?.name || '未选择' }}</text></view>
          <view class="brief-row">交单期限<text>{{ completionHours }} 小时</text></view>
          <view class="brief-row" @click="stage=2">奖励预算<text>{{ rewardDisplay }} × {{ quota }} 份 ›</text></view>
          <view class="brief-total">预计锁定 {{ budgetText }} · {{ matchingPool ? '预算充足' : '请检查预算' }}</view>
          <text v-if="materialIssue" class="field-error">{{ materialIssue }}</text>
        </view>
        <view class="checklist"><text>✓ 发布者身份为任务发布管理员，发布会话与普通用户隔离</text><text>✓ 奖励预算足额后才允许发布，不向接单用户收取押金</text><text>✓ 任务步骤、截图/文字材料和审核期限形成完整快照</text><text>✓ 余额奖励、高额预算和敏感内容按规则进入复核</text><text>✓ 关闭任务时，未发放预算按实际占用情况释放</text></view>
        <picker :range="batchOptions" range-key="label" @change="materialBatchId=batchOptions[Number($event.detail.value)].id">
          <view class="agreement-row">一对一素材包　{{ selectedBatch ? selectedBatch.name + ' · ' + selectedBatch.set_count + ' 组' : materialBatchId ? '原素材包不可用，请重选' : batchIndex ? '请选择素材包' : '不绑定素材包' }} ›</view>
        </picker>
        <view v-if="batchError" class="agreement-row" @click="loadBatches">素材包加载失败，点击重试</view>
        <view v-else-if="selectedBatch" class="agreement-row">{{ quota > selectedBatch.set_count ? '组数不足，请减少任务名额' : selectedBatch.release_policy === 'always_void' ? '取消后素材作废' : '取消时仅回收未查看且未提交的素材' }}</view>
        <view v-else-if="!batches.length" class="agreement-row">当前账号暂无可用素材包</view>
        <view class="agreement-row" @click="hideMaterialPack=!hideMaterialPack"><text :class="['check',{checked:hideMaterialPack}]">✓</text><text>接单前隐藏任务素材包（示例图 / 视频 / 外链 / 口令）</text></view>
        <input v-model="publisherAlias" class="textarea alias-input" maxlength="40" placeholder="发布人代称（选填）：如「某知名奶茶」，接单前用于代替真实昵称" />
        <textarea v-model="rulesText" class="textarea" placeholder="补充发布规则，每行一条（选填）" />
        <view class="agreement-row" @click="agreed=!agreed"><text :class="['check',{checked:agreed}]">✓</text><text>已阅读并同意《悬赏发布规则》，确认信息真实、预算来源合规且验收标准明确。</text></view>
      </view>

      <view class="tip-note"><image src="/static/mine/info.svg" mode="aspectFit" style="width:26rpx;height:26rpx;vertical-align:middle;flex:none" /> 发布即托管积分到平台，任务完成并确认后支付给接单同学；超时未确认系统将自动结算。</view>

      <view v-if="listLoading" class="card list-state"><view class="loading-line" /><view class="loading-line short" /><view class="loading-line" /></view>
      <view v-else-if="listError" class="card list-state error-state"><text class="state-icon">!</text><text class="state-title">发布列表加载失败</text><text class="state-copy">{{ listError }}</text><button class="refresh-button" @click="load">重试</button></view>
      <view v-else-if="!tasks.length" class="card list-state empty-state"><text class="state-icon">稿</text><text class="state-title">还没有发布任务</text><text class="state-copy">先保存草稿，再按预算、步骤和发布规则提交审核。</text></view>
      <view v-else class="card"><view class="published-head"><text class="card-title">我的发布</text><text class="section-copy">{{ tasks.length }} 个任务</text></view><view v-for="task in tasks" :key="task.id" class="published-row" @click="openTask(task.id)"><view><text class="published-title">{{ task.title }}</text><text class="published-status">{{ statusText(task.status) }} · 查看进度与管理</text></view><button v-if="task.status==='draft'" class="mini-publish" :disabled="working" @click.stop="publishExisting(task.id)">申请发布</button><text v-else class="row-arrow">›</text></view></view>

      <view class="bottom-space" />
    </template>
    </template>
    </template>

    <view v-if="accessGranted && publisherToken && !sessionWorking && !sessionError" class="action-bar" :class="{'first-step':stage===0,'last-step':stage===4}">
      <button v-if="stage>0" class="ab-duo ghost" :disabled="working || coverWorking || stepMediaBusy" @click="stage--">上一步</button>
      <button v-if="stage<4" class="ab-duo primary" :disabled="working || coverWorking || stepMediaBusy" @click="nextStage">{{ batchIndex && stage===2 ? '确认奖励配置' : '下一步' }}</button>
      <template v-else>
        <button class="ab-duo ghost" :disabled="working || stepMediaBusy" :loading="working" @click="saveTask(false)">{{ editingStatus==='draft' ? '保存草稿' : (editingTaskId ? '保存新版本' : '存草稿') }}</button>
        <button v-if="!editingTaskId || editingStatus==='draft'" class="ab-duo primary" :disabled="working || stepMediaBusy || !agreed || !matchingPool" :loading="working" @click="saveTask(true)">发布任务</button>
      </template>
    </view>
  </view>
</template>

<script setup lang="ts">
const publisherInset=uni.getSystemInfoSync().statusBarHeight || 0
import { listPublisherBatches, type PublisherBatch } from '@/api/publisher'
import { computed, ref, watch } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { chooseAndUploadPublisherMedia, chooseAndUploadPublisherVideo, createMyPublisherSession, createPublisherTask, getPublisherOptions, getPublisherTask, importPublisherMediaUrl, listPublisherPools, listPublisherTasks, publishPublisherTask, updatePublisherTask, type PublisherPool, type PublisherScenarioOption, type PublisherStep, type PublisherTask } from '@/api/publisher'
import { useAuthStore } from '@/stores/auth'
import { getTalentMeta, type TalentLevelRule, type TalentTaskCategoryOption } from '@/api/talent'
import { navigateToLogin } from '@/utils/authRedirect'
import { clearPublisherSession, isPublisherAccessError, persistPublisherSession, readPublisherSession } from '@/utils/publisherSession'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_task_publish'))

const stages=['基础信息','时限频率','奖励预算','任务步骤','发布确认']
const scenarioOptions=ref<PublisherScenarioOption[]>([])
const categoryOptions=[{value:'campaign',label:'活动'},{value:'commerce',label:'商城'},{value:'community',label:'社区'},{value:'research',label:'调研'},{value:'daily',label:'日常'},{value:'onboarding',label:'新手'}]
const deviceOptions=[{value:'all',label:'全部'},{value:'android',label:'安卓'},{value:'ios',label:'苹果'}]
const ordinaryTypes=[{value:'one_time',label:'每人一次',tip:'一个账号仅能领取一次'},{value:'daily',label:'每日一次',tip:'每天生成独立领取周期'},{value:'weekly',label:'每周一次',tip:'自然周内只能领取一次'},{value:'repeatable',label:'每日可重复',tip:'每日重置领取周期'}]
const inputTypeOptions:[{value:PublisherStep['input_type'];label:string},...Array<{value:PublisherStep['input_type'];label:string}>]=[{value:'none',label:'完成确认'},{value:'text',label:'文字'},{value:'image',label:'截图'},{value:'text_image',label:'文字＋截图'},{value:'link',label:'访问/复制链接'}]

const auth=useAuthStore()
const publisherToken=ref('');const publisherName=ref('');const working=ref(false);const stage=ref(0);const tasks=ref<PublisherTask[]>([]);const pools=ref<PublisherPool[]>([]);const listLoading=ref(false);const listError=ref('')
const accessChecking=ref(true);const accessGranted=ref(false);const accessDeniedReason=ref('当前账号暂无任务发布权限。');const sessionWorking=ref(false);const sessionError=ref('')
const pendingEditId=ref('');const editingTaskId=ref<string|null>(null);const editingTaskTitle=ref('');const editingVersion=ref<number|null>(null);const editingStatus=ref('');const selectedBudgetPoolId=ref('');const editClaimStartsAt=ref('');const editClaimEndsAt=ref('');const editSubmitEndsAt=ref('')
const scenario=ref('user_bounty');const category=ref('campaign');const device=ref('all');const title=ref('');const projectName=ref('');const coverImageUrl=ref('');const coverAction=ref<'upload'|'import'|null>(null);const description=ref('');const tagOptions=ref<string[]>([]);const selectedTags=ref<string[]>(['悬赏','活动'])
const claimDays=ref(7);const completionHours=ref(24);const reviewHours=ref(48);const submissionLimit=ref(3);const taskType=ref('one_time')
const rewardType=ref<'points'|'wallet_balance'>('points');const rewardUnit=ref(100);const quota=ref(10);const rulesText=ref('');const agreed=ref(false);const publisherAlias=ref('');const hideMaterialPack=ref(false)
const batches = ref<PublisherBatch[]>([])
const platformNames=['普通单份','小红书多账号','抖音多账号','快手多账号','视频号多账号']
const platformCodes=['','xiaohongshu','douyin','kuaishou','wechat_channels']
const taskTypeOptions=computed(()=>batchIndex.value?[
  {value:'one_time',label:'整个活动',tip:'活动期间共用上限'},
  {value:'daily',label:'每天',tip:'按自然日重置'},
  {value:'weekly',label:'每周',tip:'按自然周重置'},
  {value:'repeatable',label:'每日重复',tip:'按自然日重置'},
]:ordinaryTypes)
const batchIndex=ref(0),batchLimit=ref('10'),batchFollowers=ref('0')
const materialBatchId = ref('')
const batchError = ref(false)
const batchOptions = computed(() => [
  { id: '', label: '不绑定素材包' },
  ...batches.value.map(b => ({ id: b.id, label: b.name + ' · ' + b.set_count + ' 组' }))
])
const selectedBatch = computed(() => batches.value.find(b => b.id === materialBatchId.value))
async function loadBatches() {
  batchError.value = false
  try { batches.value = await listPublisherBatches(publisherToken.value) }
  catch { batches.value = []; batchError.value = true }
}

const steps=ref<PublisherStep[]>([{id:'step-1',title:'完成任务并提交凭证',description:'按照任务说明完成操作，并提交能够验证结果的截图和文字说明。',input_type:'text_image',required:true}])
const talentCategories=ref<TalentTaskCategoryOption[]>([]);const talentLevels=ref<TalentLevelRule[]>([]);const talentCategoryCode=ref('');const minLevelCode=ref('')
const isTalentPublisher=computed(()=>auth.user?.can_publish_talent_tasks===true&&auth.user?.can_publish_tasks!==true)
const availableScenarioOptions=computed(()=>scenarioOptions.value.filter(item=>{
  if(isTalentPublisher.value)return item.talent_only
  if(auth.user?.can_publish_talent_tasks!==true)return !item.talent_only
  return true
}).map(item=>({value:item.code,label:item.name,tip:item.description||'',talent_only:item.talent_only})))
const selectedScenarioTip=computed(()=>availableScenarioOptions.value.find(item=>item.value===scenario.value)?.tip||'')
const isTalentTask=computed(()=>isTalentPublisher.value||(scenarioOptions.value.find(item=>item.code===scenario.value)?.talent_only??false))
const publishChargeText=computed(()=>{
  if(!isTalentTask.value||auth.user?.can_publish_talent_tasks!==true)return '¥0.00'
  return auth.user?.talent_publish_deposit_exempt===true?'服务费照常 · 免保证金':'发布时扣服务费+保证金'
})
const stepMediaWorking=ref<Record<string,'image'|'video'|null>>({})
const stepMediaBusy=computed(()=>Object.values(stepMediaWorking.value).some(Boolean))

// 字段级错误与整步提示：校验不再只靠 3 秒 toast。
const fieldErrors=ref<Record<string,string>>({})
const stageError=ref('')
// 本地草稿：误触返回或崩溃后可恢复到上次填写状态。
const DRAFT_KEY='task_mall_task_publisher_draft_v1'
const draftRestored=ref(false)
let draftTimer: ReturnType<typeof setTimeout> | null = null

function draftPayload(){
  return {
    batchIndex:batchIndex.value,batchLimit:batchLimit.value,batchFollowers:batchFollowers.value,materialBatchId:materialBatchId.value,
    scenario:scenario.value,category:category.value,device:device.value,title:title.value,projectName:projectName.value,
    coverImageUrl:coverImageUrl.value,description:description.value,selectedTags:selectedTags.value,
    claimDays:claimDays.value,completionHours:completionHours.value,reviewHours:reviewHours.value,submissionLimit:submissionLimit.value,
    taskType:taskType.value,rewardType:rewardType.value,rewardUnit:rewardUnit.value,quota:quota.value,rulesText:rulesText.value,
    publisherAlias:publisherAlias.value,hideMaterialPack:hideMaterialPack.value,talentCategoryCode:talentCategoryCode.value,
    minLevelCode:minLevelCode.value,steps:steps.value.map(item=>({...item})),
  }
}

function restorePublisherDraft(){
  try{
    const raw=uni.getStorageSync(DRAFT_KEY)
    if(!raw||typeof raw!=='object')return
    const draft=raw as ReturnType<typeof draftPayload>
    if(platformNames[draft.batchIndex]){
      batchIndex.value=draft.batchIndex
      batchLimit.value=String(draft.batchLimit??10)
      batchFollowers.value=String(draft.batchFollowers??0)
      materialBatchId.value=draft.materialBatchId||''
    }
    if(typeof draft.title==='string')title.value=draft.title
    if(typeof draft.description==='string')description.value=draft.description
    if(typeof draft.coverImageUrl==='string')coverImageUrl.value=draft.coverImageUrl
    if(typeof draft.projectName==='string')projectName.value=draft.projectName
    if(typeof draft.category==='string')category.value=draft.category
    if(typeof draft.device==='string')device.value=draft.device
    if(typeof draft.scenario==='string'&&draft.scenario)scenario.value=draft.scenario
    if(Array.isArray(draft.selectedTags))selectedTags.value=draft.selectedTags
    if(Number(draft.claimDays)>0)claimDays.value=Number(draft.claimDays)
    if(Number(draft.completionHours)>0)completionHours.value=Number(draft.completionHours)
    if(Number(draft.reviewHours)>0)reviewHours.value=Number(draft.reviewHours)
    if(Number(draft.submissionLimit)>0)submissionLimit.value=Number(draft.submissionLimit)
    if(typeof draft.taskType==='string')taskType.value=draft.taskType
    if(draft.rewardType==='points'||draft.rewardType==='wallet_balance')rewardType.value=draft.rewardType
    if(Number(draft.rewardUnit)>0)rewardUnit.value=Number(draft.rewardUnit)
    if(Number(draft.quota)>0)quota.value=Number(draft.quota)
    if(typeof draft.rulesText==='string')rulesText.value=draft.rulesText
    if(typeof draft.publisherAlias==='string')publisherAlias.value=draft.publisherAlias
    hideMaterialPack.value=draft.hideMaterialPack===true
    if(typeof draft.talentCategoryCode==='string')talentCategoryCode.value=draft.talentCategoryCode
    if(typeof draft.minLevelCode==='string')minLevelCode.value=draft.minLevelCode
    if(Array.isArray(draft.steps)&&draft.steps.length)steps.value=draft.steps
    draftRestored.value=true
  }catch{/* 草稿损坏时忽略，按空表单继续 */}
}

function scheduleDraftSave(){
  if(pendingEditId.value||editingTaskId.value)return
  if(draftTimer)clearTimeout(draftTimer)
  draftTimer=setTimeout(()=>{
    try{uni.setStorageSync(DRAFT_KEY,draftPayload())}catch{/* 存储已满时忽略，不阻断填写 */}
  },400)
}

function clearDraft(){
  if(draftTimer)clearTimeout(draftTimer)
  draftTimer=null
  try{uni.removeStorageSync(DRAFT_KEY)}catch{/* ignore */}
  draftRestored.value=false
}

const requiredBudget=computed(()=>rewardType.value==='points'?Math.max(0,Math.round(rewardUnit.value))*Math.max(0,Math.round(quota.value)):Math.max(0,Math.round(rewardUnit.value*100))*Math.max(0,Math.round(quota.value)))
const selectedPool=computed(()=>pools.value.find(item=>item.id===selectedBudgetPoolId.value)||null)
const materialIssue=computed(()=>{
  if(!materialBatchId.value)return batchIndex.value?'多账号任务必须选择素材包':''
  if(!selectedBatch.value)return '素材包不可用，请重新选择'
  const missing=quota.value-selectedBatch.value.set_count
  return missing>0?'还缺 '+missing+' 组素材，请更换素材包或减少名额':''
})
const matchingPool=computed(()=>selectedPool.value?(selectedPool.value.available_amount>=requiredBudget.value?selectedPool.value:null):pools.value.find(item=>item.available_amount>=requiredBudget.value)||null)
const budgetText=computed(()=>rewardType.value==='points'?`${requiredBudget.value} 积分`:`¥${(requiredBudget.value/100).toFixed(2)}`)
const rewardDisplay=computed(()=>rewardType.value==='points'?`${rewardUnit.value}积分`:`¥${Number(rewardUnit.value||0).toFixed(2)}`)
const coverWorking=computed(()=>coverAction.value!==null)
let enteringPublisher=false
let leavingPublisher=false

const preferTalent=ref(false)
onLoad((options)=>{
  preferTalent.value=options?.kind==='talent'
  pendingEditId.value=String(options?.edit||'')
  // 新建任务时恢复本地草稿；编辑已有任务不读草稿，避免覆盖线上版本。
  if(!pendingEditId.value){
    restorePublisherDraft()
    watch(()=>JSON.stringify(draftPayload()),()=>scheduleDraftSave())
  }
})
onShow(async()=>{await modules.ensureReady();if(!moduleEnabled.value)return;void enterPublisher()})

async function enterPublisher(){
  if(enteringPublisher||leavingPublisher)return
  enteringPublisher=true
  // 已通过权限校验后返回本页时静默刷新，避免重复展示「正在确认任务发布权限」。
  const silent=accessGranted.value&&Boolean(publisherToken.value)
  if(!silent)accessChecking.value=true
  sessionError.value=''
  try{
    if(!auth.isAuthenticated){clearPublisherSession();publisherToken.value='';accessGranted.value=false;accessDeniedReason.value='请先登录后再进入任务发布中心。';navigateToLogin(publisherReturnUrl());return}
    await auth.fetchCurrentUser()
    if(!auth.isAuthenticated){clearPublisherSession();publisherToken.value='';accessGranted.value=false;accessDeniedReason.value='登录状态已失效，请重新登录。';navigateToLogin(publisherReturnUrl());return}
    if(auth.user?.can_publish_tasks!==true&&auth.user?.can_publish_talent_tasks!==true){await exitPublisherWithMessage('当前账号暂无任务发布权限。');return}

    accessGranted.value=true;accessChecking.value=false;sessionWorking.value=true
    const saved=readPublisherSession(auth.user.id)
    if(saved){publisherToken.value=saved.token;publisherName.value=saved.name}
    else{
      const session=await createMyPublisherSession(auth.accessToken)
      publisherToken.value=session.access_token;publisherName.value=session.publisher.admin_display_name
      persistPublisherSession(session,auth.user.id)
    }
    await Promise.all([load(),loadPools(),loadTalentMeta(),loadPublishOptions(),loadBatches()])
    if(pendingEditId.value&&editingTaskId.value!==pendingEditId.value)await loadEditTask(pendingEditId.value)
  }catch(error){
    if(!handlePublisherAccessError(error))sessionError.value=error instanceof Error?error.message:'发布身份连接失败，请稍后重试。'
  }finally{accessChecking.value=false;sessionWorking.value=false;enteringPublisher=false}
}

function publisherReturnUrl(){return pendingEditId.value?`/pages/publisher/index?edit=${encodeURIComponent(pendingEditId.value)}`:'/pages/publisher/index'}
function retryPublisherSession(){clearPublisherSession();publisherToken.value='';void enterPublisher()}
function leavePublisher(){const pages=getCurrentPages();if(pages.length>1){uni.navigateBack({delta:1});return}uni.reLaunch({url:'/pages/account/index'})}
async function exitPublisherWithMessage(message:string){
  if(leavingPublisher)return
  leavingPublisher=true;clearPublisherSession();publisherToken.value='';accessGranted.value=false;accessDeniedReason.value=message
  await uni.showModal({title:'无法进入任务发布中心',content:message,showCancel:false,confirmText:'返回我的'})
  uni.reLaunch({url:'/pages/account/index'})
}
function handlePublisherAccessError(error:unknown){if(!isPublisherAccessError(error))return false;void exitPublisherWithMessage(error instanceof Error?error.message:'发布身份已失效，请重新进入。');return true}
function openTask(id:string){uni.navigateTo({url:`/pages/publisher-task-detail/index?id=${id}`})}
async function load(){if(!publisherToken.value)return;listLoading.value=true;listError.value='';try{tasks.value=(await listPublisherTasks(publisherToken.value)).items}catch(error){listError.value=error instanceof Error?error.message:'请检查网络后重试';toastError(error,'发布列表加载失败')}finally{listLoading.value=false}}
async function loadPools(){if(!publisherToken.value)return;try{pools.value=await listPublisherPools(publisherToken.value,rewardType.value==='points'?'points':'wallet_cash')}catch(error){toastError(error,'预算池加载失败')}}
async function loadTalentMeta(){if(!auth.accessToken)return;try{const meta=await getTalentMeta(auth.accessToken);talentCategories.value=meta.task_categories||[];talentLevels.value=meta.levels||[]}catch{talentCategories.value=[];talentLevels.value=[]}}
async function loadPublishOptions(){
  if(!publisherToken.value)return
  try{
    const options=await getPublisherOptions(publisherToken.value)
    scenarioOptions.value=options.scenarios||[]
    tagOptions.value=(options.tags||[]).map(item=>item.name)
    selectedTags.value=selectedTags.value.filter(tag=>tagOptions.value.includes(tag))
    if (preferTalent.value && !pendingEditId.value && !editingTaskId.value) {
      const talent = availableScenarioOptions.value.find(option => option.talent_only)
      if (talent) scenario.value = talent.value
      preferTalent.value = false
    }
    if(!availableScenarioOptions.value.some(item=>item.value===scenario.value))scenario.value=availableScenarioOptions.value[0]?.value||''
    if(!isTalentTask.value){talentCategoryCode.value='';minLevelCode.value=''}
  }catch(error){scenarioOptions.value=[];tagOptions.value=[];selectedTags.value=[];toastError(error,'任务类型和标签加载失败')}
}
function selectScenario(value:string){
  scenario.value=value
  if(!isTalentTask.value){talentCategoryCode.value='';minLevelCode.value=''}
}
function toggleTag(tag:string){
  if(selectedTags.value.includes(tag)){selectedTags.value=selectedTags.value.filter(item=>item!==tag);return}
  if(selectedTags.value.length>=10){uni.showToast({title:'最多选择 10 个标签',icon:'none'});return}
  selectedTags.value=[...selectedTags.value,tag]
}
async function loadEditTask(id:string){if(!publisherToken.value)return;working.value=true;try{const task=await getPublisherTask(publisherToken.value,id);editingTaskId.value=task.id;editingTaskTitle.value=task.title;editingVersion.value=task.version;editingStatus.value=task.status;scenario.value=task.business_scenario||'user_bounty';category.value=task.category||'campaign';device.value=task.supported_devices?.length===1?task.supported_devices[0]:'all';title.value=task.title;projectName.value=task.project_name||'';coverImageUrl.value=task.cover_image_url||'';description.value=task.description_text||task.description||'';selectedTags.value=(task.tags||[]).filter(tag=>tagOptions.value.includes(tag));taskType.value=task.task_type||'one_time';claimDays.value=Math.max(1,Math.ceil((new Date(task.claim_ends_at||Date.now()).getTime()-new Date(task.claim_starts_at||Date.now()).getTime())/86400000));completionHours.value=task.completion_window_hours||24;reviewHours.value=task.review_deadline_hours||48;submissionLimit.value=task.submission_limit||3;editClaimStartsAt.value=task.claim_starts_at||'';editClaimEndsAt.value=task.claim_ends_at||'';editSubmitEndsAt.value=task.submit_ends_at||'';const reward=task.rewards?.[0];rewardType.value=reward?.type==='wallet_balance'?'wallet_balance':'points';rewardUnit.value=rewardType.value==='points'?Number(reward?.points||0):Number(reward?.balance_amount||0)/100;quota.value=Number(task.reward_quota_total||10);selectedBudgetPoolId.value=task.reward_budget_bindings?.[0]?.budget_pool_id||'';await loadPools();rulesText.value=Array.isArray(task.rules)?task.rules.join('\n'):'';talentCategoryCode.value=task.talent_category_code||'';minLevelCode.value=task.min_level_code||'';publisherAlias.value=(task as { publisher_alias?: string | null }).publisher_alias||'';hideMaterialPack.value=task.hide_material_pack_before_claim===true;batchIndex.value=Math.max(0,platformCodes.indexOf((task as any).account_batch?.platform));batchLimit.value=String((task as any).account_batch?.limit||10);batchFollowers.value=String((task as any).account_batch?.followers||0);materialBatchId.value=task.material_batch?.id||'';steps.value=(task.steps||[]).map((item,index)=>({...item,id:item.id||`step-${index+1}`,description:item.description||'',required:item.required!==false,input_type:item.input_type||'none'}));if(!steps.value.length)steps.value=[{id:'step-1',title:'',description:'',input_type:'text_image',required:true}];if(!availableScenarioOptions.value.some(item=>item.value===scenario.value))scenario.value=availableScenarioOptions.value[0]?.value||'';if(!isTalentTask.value){talentCategoryCode.value='';minLevelCode.value=''}stage.value=0}catch(error){toastError(error,'编辑任务加载失败')}finally{working.value=false}}
async function changeRewardType(value:'points'|'wallet_balance'){rewardType.value=value;rewardUnit.value=value==='points'?100:1;selectedBudgetPoolId.value='';await loadPools()}
async function uploadCover(){if(!publisherToken.value)return;coverAction.value='upload';try{const asset=await chooseAndUploadPublisherMedia(publisherToken.value);coverImageUrl.value=asset.url;uni.showToast({title:'封面已保存到当前存储',icon:'success'})}catch(error){if(!(error instanceof Error&&error.message==='已取消选择图片。'))toastError(error,'封面上传失败')}finally{coverAction.value=null}}
async function rehostCover(){const url=coverImageUrl.value.trim();if(!publisherToken.value||!validCoverUrl(url))return uni.showToast({title:'请先填写有效的 HTTPS 图片链接',icon:'none'});coverAction.value='import';try{const asset=await importPublisherMediaUrl(publisherToken.value,url);coverImageUrl.value=asset.url;uni.showToast({title:'图片已转存',icon:'success'})}catch(error){toastError(error,'链接转存失败')}finally{coverAction.value=null}}
async function uploadStepImage(step:PublisherStep){
  if(!publisherToken.value||stepMediaWorking.value[step.id])return
  stepMediaWorking.value={...stepMediaWorking.value,[step.id]:'image'}
  try{const asset=await chooseAndUploadPublisherMedia(publisherToken.value);step.example_image_url=asset.url;uni.showToast({title:'案例图片已保存',icon:'success'})}catch(error){if(!(error instanceof Error&&error.message==='已取消选择图片。'))toastError(error,'案例图片上传失败')}finally{const next={...stepMediaWorking.value};delete next[step.id];stepMediaWorking.value=next}
}
async function uploadStepVideo(step:PublisherStep){
  if(!publisherToken.value||stepMediaWorking.value[step.id])return
  stepMediaWorking.value={...stepMediaWorking.value,[step.id]:'video'}
  try{const asset=await chooseAndUploadPublisherVideo(publisherToken.value);step.example_video_url=asset.url;uni.showToast({title:'案例视频已保存',icon:'success'})}catch(error){if(!(error instanceof Error&&error.message==='已取消选择视频。'))toastError(error,'案例视频上传失败')}finally{const next={...stepMediaWorking.value};delete next[step.id];stepMediaWorking.value=next}
}
function previewStepImage(value:string){uni.previewImage({urls:[value],current:value})}
function optionLabel(options:Array<{value:string;label:string}>,value:string){return options.find(item=>item.value===value)?.label||'未配置'}
function poolAmountText(value:number){return rewardType.value==='points'?`${value} 积分`:`¥${(value/100).toFixed(2)}`}
function addStep(){if(steps.value.length>=20)return uni.showToast({title:'最多添加 20 个步骤',icon:'none'});steps.value.push({id:`step-${Date.now()}`,title:'',description:'',input_type:'image',required:true})}
function removeStep(index:number){steps.value.splice(index,1)}
function jumpStage(index:number){if(index<stage.value){stageError.value='';stage.value=index}}
function validateStage(index:number){
  fieldErrors.value={}
  stageError.value=''
  const fail=(field:string,message:string)=>{fieldErrors.value={...fieldErrors.value,[field]:message};stageError.value=message;return message}
  if(index===0&&batchIndex.value){
    if(!/^\d+$/.test(batchLimit.value)||Number(batchLimit.value)<1||Number(batchLimit.value)>100)return fail('batch','每人每周期上限须为 1–100 的整数')
    if(!/^\d+$/.test(batchFollowers.value)||Number(batchFollowers.value)>1e9)return fail('batch','粉丝数须为 0–10 亿的整数')
  }
  if(index===0&&!scenario.value)return fail('scenario','暂无可用任务类型，请联系平台工作人员')
  if(index===0&&isTalentTask.value&&!talentCategories.value.length)return fail('talent_category','后台还没有配置达人任务类目，请联系平台工作人员')
  if(index===0&&isTalentTask.value&&!talentCategoryCode.value)return fail('talent_category','请选择达人任务类目')
  if(index===0&&!title.value.trim())return fail('title','请填写任务标题')
  if(index===0&&!description.value.trim())return fail('description','请填写任务说明')
  if(index===0&&coverImageUrl.value.trim()&&!validCoverUrl(coverImageUrl.value))return fail('cover','任务封面必须使用 HTTPS 图片地址')
  // 预算与预算池前置到第一、二步提示，避免填到最后才发现额度不足。
  if(index===0&&requiredBudget.value>0&&pools.value.length>0&&!matchingPool.value)return fail('budget',`预算池可用额度不足，无法锁定 ${budgetText.value}，请先补充预算后再发布`)
  if(index===1&&(claimDays.value<1||completionHours.value<1||reviewHours.value<1||submissionLimit.value<1))return fail('limits','时限和提交次数必须大于 0')
  if(index===1&&requiredBudget.value>0&&pools.value.length>0&&!matchingPool.value)return fail('budget',`预算池可用额度不足，无法锁定 ${budgetText.value}，请先补充预算后再发布`)
  if(index===2){
    if(!Number.isSafeInteger(Number(quota.value))||quota.value<1)return fail('budget','奖励名额须为正整数')
    const unit=String(rewardUnit.value)
    if(rewardUnit.value<=0||!(rewardType.value==='points'?/^\d+$/:/^\d+(?:\.\d{1,2})?$/).test(unit))
      return fail('budget',rewardType.value==='points'?'奖励积分须为正整数':'奖励金额须大于零，最多两位小数')
    if(!Number.isSafeInteger(requiredBudget.value))return fail('budget','奖励预算超出范围')
  }
  if(index===2&&!matchingPool.value)return fail('budget',`预算池可用额度不足，无法锁定 ${budgetText.value}，请先补充预算后再发布`)
  if(index===3){
    if(stepMediaBusy.value)return fail('steps','案例素材仍在上传，请等待完成')
    if(!steps.value.length||steps.value.some(item=>!item.title.trim()||!item.description.trim()))return fail('steps','请完整填写每个任务步骤')
    for(const [stepIndex,item] of steps.value.entries()){
      const number=stepIndex+1
      if(item.input_type==='link'&&!item.link_url?.trim())return fail('steps',`第 ${number} 步必须填写访问链接`)
      if(item.link_url?.trim()&&!validCoverUrl(item.link_url.trim()))return fail('steps',`第 ${number} 步的参考链接格式不正确`)
      if(item.example_image_url?.trim()&&!validCoverUrl(item.example_image_url.trim()))return fail('steps',`第 ${number} 步的案例图片地址格式不正确`)
      if(item.example_video_url?.trim()&&!validCoverUrl(item.example_video_url.trim()))return fail('steps',`第 ${number} 步的案例视频地址格式不正确`)
    }
  }
  return ''
}
function validCoverUrl(value:string){
  if(!value||value.length>2048||value!==value.trim()||/\s/.test(value))return false
  const match=/^(https?):\/\/([^/?#]+)(?:[/?#]|$)/i.exec(value)
  if(!match||(import.meta.env.MODE === 'production' && match[1].toLowerCase()!=='https'))return false
  const authority=match[2]
  if(authority.includes('@')||authority.startsWith('['))return false
  const portIndex=authority.lastIndexOf(':')
  const host=portIndex>=0?authority.slice(0,portIndex):authority
  const port=portIndex>=0?authority.slice(portIndex+1):''
  if(portIndex>=0&&(!/^\d{1,5}$/.test(port)||Number(port)<1||Number(port)>65535))return false
  if(!host||host.length>253||!/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i.test(host))return false
  if(/^\d+(?:\.\d+){3}$/.test(host)&&host.split('.').some(part=>Number(part)>255))return false
  return true
}
function nextStage(){const error=validateStage(stage.value);if(error)return uni.showToast({title:error,icon:'none'});stageError.value='';stage.value++}
async function saveTask(publishAfter:boolean){if(!publisherToken.value||working.value)return;if(materialIssue.value)return uni.showToast({title:materialIssue.value,icon:"none"});for(let index=0;index<4;index++){const error=validateStage(index);if(error){stage.value=index;return uni.showToast({title:error,icon:'none'})}}if(publishAfter&&!agreed.value)return uni.showToast({title:'请先同意悬赏发布规则',icon:'none'});working.value=true;try{await loadPools();const budgetPool=matchingPool.value;if(!budgetPool)throw new Error('请先选择可用预算池');if(publishAfter&&budgetPool.available_amount<requiredBudget.value)throw new Error('奖励预算不足，请调整奖励或名额');const now=Date.now();const claimStart=editingTaskId.value&&editClaimStartsAt.value?editClaimStartsAt.value:new Date(now+60000).toISOString();const claimEnd=editingTaskId.value&&editClaimEndsAt.value?editClaimEndsAt.value:new Date(now+claimDays.value*86400000).toISOString();const submitEnd=editingTaskId.value&&editSubmitEndsAt.value?editSubmitEndsAt.value:new Date(new Date(claimEnd).getTime()+completionHours.value*3600000).toISOString();const reward=rewardType.value==='points'?{type:'points',points:Math.round(rewardUnit.value)}:{type:'wallet_balance',balance_amount:Math.round(rewardUnit.value*100)};const payload={business_scenario:scenario.value,project_name:projectName.value.trim()||null,cover_image_url:coverImageUrl.value.trim()||null,supported_devices:device.value==='all'?['android','ios']:[device.value],visibility:'public',category:category.value,task_type:taskType.value,participation_mode:'claim_and_submit',verification_mode:'manual',title:title.value.trim(),description:description.value.trim(),tags:[...selectedTags.value],rewards:[reward],reward_budgets:[{reward_sequence:1,budget_pool_id:budgetPool.id}],reward_quota_total:Math.round(quota.value),reward_quota_per_cycle:taskType.value==='one_time'?null:Math.round(quota.value),completion_window_hours:Math.round(completionHours.value),submission_limit:Math.round(submissionLimit.value),review_deadline_hours:Math.round(reviewHours.value),appeal_deadline_days:7,appeal_limit:1,attachment_rules:{max_count:9,max_images:9,max_image_bytes:10485760},steps:steps.value.map(item=>({...item,link_url:item.link_url?.trim()||null,copy_text:item.copy_text||null,example_image_url:item.example_image_url?.trim()||null,example_video_url:item.example_video_url?.trim()||null})),claim_starts_at:claimStart,claim_ends_at:claimEnd,submit_ends_at:submitEnd,talent_only:isTalentTask.value,publisher_alias:publisherAlias.value.trim()||null,hide_material_pack_before_claim:hideMaterialPack.value,...(batchIndex.value?{batch_platform:platformCodes[batchIndex.value],batch_limit:Number(batchLimit.value),batch_followers:Number(batchFollowers.value)}:{}),material_batch_id:materialBatchId.value||null,talent_category_code:isTalentTask.value?(talentCategoryCode.value||null):null,min_level_code:isTalentTask.value?(minLevelCode.value||null):null,rules:rulesText.value.split('\n').map(item=>item.trim()).filter(Boolean)};const task=editingTaskId.value?await updatePublisherTask(publisherToken.value,editingTaskId.value,payload,editingVersion.value||1):await createPublisherTask(publisherToken.value,payload);const wasEditing=Boolean(editingTaskId.value);editingTaskId.value=task.id;editingTaskTitle.value=task.title;editingVersion.value=task.version;editingStatus.value=task.status;pendingEditId.value=task.id;if(publishAfter)await publishPublisherTask(publisherToken.value,task.id);await load();if(publishAfter){batchIndex.value=0;batchLimit.value="10";batchFollowers.value="0";materialBatchId.value='';void loadBatches();editingTaskId.value=null;editingTaskTitle.value='';editingVersion.value=null;editingStatus.value='';pendingEditId.value=''}clearDraft();uni.showToast({title:publishAfter?'已提交发布流程':(wasEditing?'新版本已保存':'草稿已保存'),icon:'success'})}catch(error){toastError(error,publishAfter?'发布失败，当前内容已保留为草稿':'保存失败')}finally{working.value=false}}
async function publishExisting(id:string){if(!publisherToken.value)return;try{await publishPublisherTask(publisherToken.value,id);await load();uni.showToast({title:'已提交发布流程',icon:'success'})}catch(error){toastError(error,'发布失败')}}
function statusText(value:string){return({draft:'草稿',pending_approval:'待财务复核',published:'发布中',scheduled:'待开始',paused:'已暂停',closed:'已关闭'} as Record<string,string>)[value]||'状态待同步'}
function toastError(error:unknown,fallback:string){if(handlePublisherAccessError(error))return;uni.showToast({title:error instanceof Error?error.message:fallback,icon:'none'})}
</script>

<style scoped>
@import '../../pages-talent/publisher-theme.css';

.page{min-height:100vh;padding:28rpx 28rpx 180rpx;box-sizing:border-box;background:var(--pub-page,#F4F6F4)}

/* 顶部白色导航 */
.subnav{display:flex;align-items:center;justify-content:space-between;height:88rpx;padding:0 28rpx;background:#fff}
.subnav-back{display:flex;align-items:center;justify-content:center;width:64rpx;height:64rpx;border-radius:50%;background:var(--pub-page,#F4F6F4);color:var(--pub-ink,#191B1F);font-size:22px;font-weight:800}
/* #ifdef MP-WEIXIN */
/* 小程序原生导航栏已有返回键，页内返回键保留占位但不再显示，避免出现两个返回按钮 */
.subnav-back{visibility:hidden}
/* #endif */
.subnav-title{flex:1;text-align:center;color:var(--pub-ink,#191B1F);font-size:17px;font-weight:800}
.subnav-right{width:64rpx}

/* 状态卡片 */
.gate-card,.login-card,.list-state{margin-top:20rpx;padding:36rpx 28rpx;border-radius:32rpx;background:#fff;box-shadow:0 2rpx 4rpx rgba(23,26,23,.03),0 12rpx 40rpx rgba(23,26,23,.05)}
.list-state{display:flex;align-items:center;flex-direction:column;text-align:center}
.state-icon{display:flex;align-items:center;justify-content:center;width:62rpx;height:62rpx;border-radius:20rpx;background:var(--pub-soft,#E7F9EF);color:var(--pub-deep,#08A152);font-size:15px;font-weight:900}
.state-title{margin-top:14rpx;color:var(--pub-ink,#191B1F);font-size:15px;font-weight:850}
.state-copy{margin-top:7rpx;color:var(--pub-muted,#767C85);font-size:13px;line-height:1.55}
.loading-line{width:100%;height:24rpx;margin:10rpx 0;border-radius:999rpx;background:linear-gradient(100deg,var(--pub-line,#EDEFEF) 30%,var(--pub-page,#F4F6F4) 45%,var(--pub-line,#EDEFEF) 60%);background-size:220% 100%;animation:publisher-shimmer 1.2s ease-in-out infinite}
.loading-line.short{width:62%}
.error-state .state-icon{background:#FFF0EE;color:#FF3B30}
.error-state .state-title{color:#FF3B30}
.list-state .refresh-button{margin-top:18rpx}
@keyframes publisher-shimmer{0%{background-position:100% 0}100%{background-position:-100% 0}}

/* 身份条 */
.identity-strip{display:flex;align-items:center;justify-content:space-between;margin-top:18rpx;padding:20rpx 24rpx;border-radius:24rpx;background:var(--pub-soft,#E7F9EF)}
.identity-label{display:block;color:var(--pub-deep,#08A152);font-size:13px}
.identity-name{display:block;margin-top:3rpx;color:var(--pub-ink,#191B1F);font-size:14px;font-weight:800}
.verified{padding:7rpx 14rpx;border-radius:12rpx;background:var(--pub-soft,#D1F7E1);color:var(--pub-deep,#08A152);font-size:13px}
.edit-strip{display:flex;flex-direction:column;gap:5rpx;margin-top:16rpx;padding:16rpx 20rpx;border-radius:20rpx;background:#FFF7E6;color:#F2620A;font-size:13px;line-height:1.45}
.edit-strip text:first-child{font-weight:850}

/* 步骤导航 */
.stepper{margin:22rpx -28rpx 0;padding:0 28rpx;box-sizing:border-box;white-space:nowrap}
.stepper-inner{display:inline-flex;gap:12rpx}
.stage{display:flex;align-items:center;gap:8rpx;padding:14rpx 18rpx;border-radius:16rpx;background:var(--pub-line,#EDEFEF);color:var(--pub-muted,#767C85);font-size:14px}
.stage.active{background:linear-gradient(135deg,var(--pub-light,#12D978),var(--pub-deep,#08A152));color:#fff}
.stage.done{background:var(--pub-soft,#E7F9EF);color:var(--pub-deep,#08A152)}
.stage-index{display:flex;align-items:center;justify-content:center;width:32rpx;height:32rpx;border-radius:50%;background:rgba(255,255,255,.7);color:inherit;font-size:12px;font-weight:850}

/* 通用卡片 */
.card{margin-top:20rpx;padding:26rpx;border-radius:32rpx;background:#fff;box-shadow:0 2rpx 4rpx rgba(23,26,23,.03),0 12rpx 40rpx rgba(23,26,23,.05)}
.card-title{display:block;margin-bottom:18rpx;color:var(--pub-ink,#191B1F);font-size:17px;font-weight:800}
.section-copy{display:block;margin-top:6rpx;color:var(--pub-muted,#767C85);font-size:13px;line-height:1.55}

/* 任务类型宫格 */
.type-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:14rpx;margin-top:12rpx}
.type-cell{display:flex;flex-direction:column;align-items:center;padding:26rpx 14rpx;border:1rpx solid var(--pub-line,#EDEFEF);border-radius:24rpx;background:#fff}
.type-cell.active{border-color:var(--pub-accent,#0BBF63);background:var(--pub-soft,#E7F9EF)}
.type-icon{display:flex;align-items:center;justify-content:center;width:64rpx;height:64rpx;border-radius:50%;background:linear-gradient(135deg,var(--pub-light,#12D978),var(--pub-deep,#08A152));color:#fff;font-size:22px;font-weight:800}
.type-name{margin-top:14rpx;color:var(--pub-ink,#191B1F);font-size:14px}

/* 表单字段 */
.field-label{display:block;margin-top:24rpx;color:var(--pub-muted,#767C85);font-size:14px;font-weight:750}
.input,.textarea,.picker-field{width:100%;margin-top:16rpx;padding:0 24rpx;box-sizing:border-box;border:0;border-radius:20rpx;background:var(--pub-page,#F4F6F4);font-size:14px;color:var(--pub-ink,#191B1F)}
.input{height:84rpx}
.textarea{height:200rpx;padding-top:18rpx;padding-bottom:18rpx;line-height:1.55}
.textarea.short{height:130rpx}
.alias-input{height:88rpx;line-height:88rpx;margin-top:16rpx}
.picker-field{display:flex;align-items:center;justify-content:space-between;height:84rpx;color:var(--pub-ink,#191B1F)}
.char-count{display:block;margin-top:6rpx;color:#AEB3BB;font-size:12px;text-align:right}

/* 选择芯片 */
.choice-row{display:grid;grid-template-columns:repeat(3,1fr);gap:12rpx;margin-top:12rpx}
.choice-chip{padding:18rpx 14rpx;border:1rpx solid var(--pub-line,#EDEFEF);border-radius:18rpx;background:#fff}
.choice-chip.active{border-color:var(--pub-accent,#0BBF63);background:var(--pub-soft,#E7F9EF);color:var(--pub-deep,#08A152)}
.choice-chip text,.choice-chip small{display:block}
.choice-chip text{font-size:14px;font-weight:800}
.choice-chip small{margin-top:6rpx;color:#AEB3BB;font-size:12px;line-height:1.35}
.choice-chip.small{min-height:88rpx}
.inline-choices{display:flex;gap:14rpx;margin-top:12rpx}
.inline-choice{padding:14rpx 28rpx;border:1rpx solid var(--pub-line,#EDEFEF);border-radius:14rpx;color:var(--pub-muted,#767C85);font-size:14px}
.inline-choice.active{border-color:var(--pub-accent,#0BBF63);background:var(--pub-soft,#E7F9EF);color:var(--pub-deep,#08A152);font-weight:800}

/* 字段网格 */
.field-grid{display:grid;grid-template-columns:1fr 1fr;gap:0 16rpx}
.field-grid.two{margin-top:4rpx}
.input.compact{margin-top:10rpx}

/* 提示 */
.rule-note,.risk-note{margin-top:22rpx;padding:20rpx;border-radius:16rpx;background:#FFF7E6;color:#F2620A;font-size:13px;line-height:1.6}
.rule-note text{display:block}
.rule-note text:first-child{font-weight:850}
.tip-note{display:block;margin-top:20rpx;padding:20rpx;border-radius:16rpx;background:var(--pub-soft,#E7F9EF);color:var(--pub-deep,#08A152);font-size:13px;line-height:1.55}

/* 预算 */
.budget-summary{display:grid;grid-template-columns:1fr 1fr;gap:14rpx;margin-top:22rpx}
.budget-summary>view{padding:22rpx;border-radius:18rpx;background:var(--pub-page,#F4F6F4)}
.budget-label{display:block;color:var(--pub-muted,#767C85);font-size:13px}
.budget-value,.budget-free{display:block;margin-top:7rpx;font-size:19px;font-weight:850}
.budget-value{color:#FF3B30}
.budget-free{color:var(--pub-deep,#08A152)}
.pool-card{margin-top:16rpx;padding:22rpx;border:1rpx dashed var(--pub-accent,#0BBF63);border-radius:18rpx;background:var(--pub-page,#F4F6F4)}
.pool-title{display:block;font-size:14px;font-weight:850;color:var(--pub-ink,#191B1F)}
.pool-ok,.pool-error{display:block;margin-top:9rpx;font-size:13px}
.pool-ok{color:var(--pub-deep,#08A152)}
.pool-error{color:#FF3B30}
.refresh-button{height:56rpx;margin:14rpx 0 0;padding:0 20rpx;border:0;border-radius:14rpx;background:#fff;color:var(--pub-deep,#08A152);font-size:13px;line-height:56rpx}
.refresh-button::after{border:0}

/* 步骤编辑器 */
.step-editor{margin-top:18rpx;padding:22rpx;border:1rpx solid var(--pub-line,#EDEFEF);border-radius:20rpx;background:#FAFAFA}
.step-editor-head{display:flex;align-items:center;justify-content:space-between;font-size:14px;font-weight:850;color:var(--pub-ink,#191B1F)}
.step-media-row{display:flex;align-items:center;gap:12rpx}
.step-media-row .input{flex:1;min-width:0}
.step-upload{width:160rpx;height:64rpx;flex:none;margin:0;padding:0;border:0;border-radius:14rpx;background:var(--pub-soft,#E7F9EF);color:var(--pub-deep,#08A152);font-size:12px;line-height:64rpx}
.step-upload::after{border:0}
.step-case-image{display:block;width:100%;max-height:420rpx;margin-top:14rpx;border-radius:16rpx;background:var(--pub-line,#EDEFEF)}
.step-case-video{display:block;width:100%;height:360rpx;margin-top:14rpx;border-radius:16rpx;background:#111}
.field-help{display:block;margin-top:10rpx;color:var(--pub-muted,#767C85);font-size:12px;line-height:1.55}
.field-error{display:block;margin-top:8rpx;color:#FF3B30;font-size:12px;line-height:1.5}
.input.invalid,.textarea.invalid{border-color:#FFB4AC;background:#FFF7F6}
.budget-strip{display:flex;gap:12rpx;margin:16rpx 0 0}
.budget-strip>view{flex:1;padding:20rpx 22rpx;border-radius:18rpx;background:#fff;box-shadow:0 8rpx 22rpx rgba(23,26,23,.04)}
.bs-label{display:block;color:var(--pub-muted,#767C85);font-size:12px}
.bs-value{display:block;margin-top:6rpx;color:#FF3B30;font-size:17px;font-weight:850}
.bs-pool{display:block;margin-top:6rpx;color:var(--pub-deep,#08A152);font-size:17px;font-weight:850}
.bs-pool.bad{color:#FF3B30}
.draft-strip{display:flex;align-items:center;justify-content:space-between;margin-top:14rpx;padding:16rpx 22rpx;border-radius:16rpx;background:#EAF2FF;color:#345EC8;font-size:12px}
.draft-strip text:last-child{font-weight:800;text-decoration:underline}
.stage-error{margin-top:14rpx;padding:16rpx 22rpx;border-radius:16rpx;background:#FFEEEA;color:#C8372D;font-size:13px;line-height:1.5}
.delete-link{color:#FF3B30;font-size:13px;font-weight:500}
.required-row,.agreement-row{display:flex;align-items:flex-start;gap:12rpx;margin-top:18rpx;color:var(--pub-muted,#767C85);font-size:14px;line-height:1.55}
.check{display:flex;align-items:center;justify-content:center;width:34rpx;height:34rpx;flex:none;border:1rpx solid var(--pub-line,#EDEFEF);border-radius:9rpx;color:transparent}
.check.checked{border-color:var(--pub-accent,#0BBF63);background:var(--pub-accent,#0BBF63);color:#fff}
.add-step{height:66rpx;margin-top:18rpx;border:1rpx dashed var(--pub-accent,#0BBF63);border-radius:16rpx;background:var(--pub-soft,#E7F9EF);color:var(--pub-deep,#08A152);font-size:14px;line-height:66rpx}
.add-step::after{border:0}

/* 发布确认卡片 */
.review-card{margin-top:20rpx;padding:24rpx;border-radius:24rpx;background:linear-gradient(135deg,var(--pub-light,#12D978),var(--pub-deep,#08A152));color:#fff}
.review-title{display:block;font-size:19px;font-weight:850}
.review-copy{display:block;margin-top:7rpx;color:rgba(255,255,255,.72);font-size:13px}
.review-metrics{display:grid;grid-template-columns:repeat(4,1fr);margin-top:24rpx}
.review-metrics view{text-align:center;border-right:1rpx solid rgba(255,255,255,.2)}
.review-metrics view:last-child{border-right:0}
.review-metrics strong,.review-metrics small{display:block}
.review-metrics strong{font-size:15px}
.review-metrics small{margin-top:5rpx;color:rgba(255,255,255,.65);font-size:12px}
.checklist{margin-top:18rpx;padding:20rpx;border-radius:18rpx;background:var(--pub-soft,#E7F9EF)}
.checklist text{display:block;margin:8rpx 0;color:var(--pub-deep,#08A152);font-size:13px;line-height:1.5}

/* 我的发布列表 */
.published-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:12rpx}
.published-row{display:flex;align-items:center;justify-content:space-between;padding:20rpx 0;border-bottom:1rpx solid var(--pub-line,#EDEFEF)}
.published-row:last-child{border-bottom:0}
.published-title{display:block;font-size:14px;font-weight:800;color:var(--pub-ink,#191B1F)}
.published-status{display:block;margin-top:4rpx;color:var(--pub-muted,#767C85);font-size:13px}
.mini-publish{height:54rpx;margin:0;padding:0 20rpx;border:0;border-radius:14rpx;background:linear-gradient(135deg,var(--pub-light,#12D978),var(--pub-deep,#08A152));color:#fff;font-size:13px;line-height:54rpx}
.mini-publish::after{border:0}
.row-arrow{color:#AEB3BB;font-size:18px}

/* 封面与媒体 */
.cover-preview{position:relative;overflow:hidden;width:100%;height:260rpx;margin-top:14rpx;border-radius:18rpx;background:var(--pub-page,#F4F6F4)}
.cover-preview image{width:100%;height:100%}
.cover-remove{position:absolute;right:14rpx;top:14rpx;padding:9rpx 16rpx;border-radius:12rpx;background:rgba(25,27,31,.78);color:#fff;font-size:13px}
.media-actions{display:grid;grid-template-columns:1fr 1fr;gap:14rpx;margin-top:14rpx}
.media-button{height:64rpx;margin:0;border:1rpx solid var(--pub-line,#EDEFEF);border-radius:16rpx;background:#fff;color:var(--pub-deep,#08A152);font-size:14px;line-height:62rpx}
.media-button.primary{border:0;background:linear-gradient(135deg,var(--pub-light,#12D978),var(--pub-deep,#08A152));color:#fff}
.media-button::after{border:0}
.media-button[disabled]{opacity:.52}
.media-hint{display:block;margin-top:12rpx;color:#AEB3BB;font-size:13px;line-height:1.55}

/* 底部操作栏 */
.action-bar{position:fixed;right:0;bottom:0;left:0;display:grid;grid-template-columns:repeat(2,1fr);gap:14rpx;padding:24rpx 28rpx;padding-bottom:calc(24rpx + env(safe-area-inset-bottom));background:#fff;border-top:1rpx solid var(--pub-line,#EDEFEF)}
.ab-duo{height:88rpx;margin:0;border:0;border-radius:24rpx;font-size:15px;font-weight:800;line-height:88rpx}
.ab-duo::after{border:0}
.ab-duo.ghost{background:#fff;border:1rpx solid var(--pub-line,#EDEFEF);color:var(--pub-ink,#191B1F)}
.ab-duo.primary{background:linear-gradient(135deg,var(--pub-light,#12D978),var(--pub-deep,#08A152));color:#fff}
.ab-duo[disabled]{opacity:.52}

.bottom-space{height:40rpx}

/* 响应式 */
@media screen and (min-width:768px){.page{width:750rpx;margin:0 auto}}

.publisher-banner{display:flex;align-items:center;gap:18rpx;margin-top:22rpx;background:linear-gradient(118deg,#074638,#107958);border-radius:32rpx;padding:30rpx;color:white}
.publisher-copy{flex:1;min-width:0}.publisher-caption,.publisher-heading,.publisher-tip{display:block}
.publisher-caption{font-size:23rpx;color:#c2f4d9}.publisher-heading{font-size:40rpx;font-weight:800;margin:12rpx 0}
.publisher-tip{font-size:24rpx;color:#e2fff3;line-height:1.65}.publisher-art{width:122rpx;height:122rpx;border-radius:30rpx;background:white}
.page .stepper{width:100%;margin:24rpx 0 0;padding:0}.page .stage{border-radius:36rpx;font-size:24rpx}
.page .type-cell{height:auto;min-height:126rpx;border-radius:22rpx}.page .type-icon{color:#fff;font-size:30rpx}
.type-scope{font-size:20rpx;color:var(--pub-muted,#57776b);display:block}.page .card{border-radius:28rpx;box-shadow:0 8rpx 24rpx rgba(19,66,49,.045)}
</style>
<style scoped>
.page .publisher-banner{display:flex;align-items:center;flex-direction:row-reverse;justify-content:flex-end;gap:24rpx;background:#fff;color:#17281f;border-radius:28rpx;border:1px solid #e4eee7;padding:24rpx;min-height:0}
.page .publisher-banner .publisher-art{position:relative;overflow:hidden;pointer-events:none;flex:none;width:114rpx;height:114rpx;border-radius:20rpx;opacity:1;transform:none}
.page .publisher-banner .publisher-copy{min-width:0;padding:0}
.page .publisher-banner .publisher-heading{color:#173425;font-size:34rpx}
.page .publisher-banner .publisher-caption{color:#007848}
.page .publisher-banner .publisher-tip{color:#64756b}
.page .claim-modes{display:grid;grid-template-columns:1fr 1fr;gap:18rpx}
.page .claim-modes .inline-choice{padding:28rpx 12rpx;text-align:center;font-size:27rpx;border-radius:20rpx}
.page .inline-choice.active{background:#edfff5;border:2rpx solid #00af62;color:#00834b}
.batch-flow .review-card{background:#effbf4;color:#142e20;border:1px solid #caeed9}
.batch-flow .review-card .review-title,.batch-flow .review-metrics strong{color:#144d32}
.batch-flow .review-card .review-copy,.batch-flow .review-metrics small{color:#4f7060}
.page .action-bar .ab-duo.primary{border-radius:60rpx}
.page .card-title{border-left:6rpx solid #00ad60;padding-left:16rpx}

.page:not(.talent-flow){background:#f4f8f5 url('/static/task-v2/sky.jpg') center top / 100% 260rpx no-repeat}
.page .subnav{background:transparent}
.page .publisher-banner{margin-top:18rpx}
.page .claim-modes{grid-template-columns:1fr}
.page .claim-modes .inline-choice{display:block;text-align:left;line-height:1.5;padding:20rpx 28rpx;white-space:normal;height:auto}
.page .claim-modes .inline-choice:before{display:inline-block;content:'';height:18rpx;width:18rpx;border-radius:50%;border:4rpx solid #dae3dc;vertical-align:middle;margin-right:14rpx}
.page .claim-modes .inline-choice.active:before{background:#00ad60;border-color:#b2efcd}
.mode-hint{display:block;margin:8rpx 0 0 40rpx;font-size:23rpx;font-weight:400;color:#5e7466}
.platform-grid{display:grid;grid-template-columns:1fr 1fr}
.page .action-bar.first-step{grid-template-columns:1fr}
.page .action-bar.last-step{grid-template-columns:repeat(3,minmax(0,1fr))}
.page .action-bar .ab-duo{width:100%;padding-inline:6rpx;font-size:26rpx}
</style>

<style scoped>
.page.page{background:#f4f8f5 url('/static/task-v2/sky.jpg') center top / 100% 240rpx no-repeat;padding-top:0;box-sizing:border-box}.page .subnav{display:flex;height:104rpx;padding-inline:0}.page .subnav-back{visibility:visible;background:#ffffffd9}.page .publisher-banner{background:white;border-radius:28rpx;padding:24rpx}.page .review-card{background:white;border:none;border-radius:28rpx}.page .stepper{background:white;border-radius:22rpx}
</style>

<style scoped>

.batch-brief{display:flex;align-items:center;gap:24rpx;padding:24rpx;background:white;border-radius:28rpx;color:#68756e;font-size:26rpx;overflow-wrap:anywhere}
.brief-art{width:124rpx;height:124rpx;flex:none;border-radius:18rpx}
.brief-title{display:block;color:#16251c;font-size:32rpx;font-weight:750;margin-bottom:10rpx}
.batch-summary-step .stepper{margin-top:16rpx}
.batch-summary-step .stage{padding:12rpx 6rpx;gap:4rpx;font-size:22rpx}
.batch-summary-step .confirm-fields,.batch-summary-step .budget-edit .pool-card{background:white;border:none;padding:0;margin-top:22rpx}
.brief-row{display:flex;justify-content:space-between;gap:18rpx;padding:22rpx 0;border-bottom:1px solid #edf1ee;font-size:27rpx;color:#64746a}
.brief-row text{color:#18291e;font-weight:650;text-align:right;overflow-wrap:anywhere}
.brief-total{padding:22rpx;color:#087a49;background:#effaf3;font-size:27rpx;border-radius:16rpx;font-weight:700;margin-top:22rpx}
.batch-summary-step .budget-summary{display:flex;flex-direction:column;gap:0}
.batch-summary-step .budget-summary>view{display:flex;justify-content:space-between;align-items:center;background:white;border-bottom:1px solid #edf1ee;padding:20rpx 0}
.batch-summary-step .budget-value,.batch-summary-step .budget-free{font-size:28rpx}

</style>

<style scoped>
.batch-summary-step .stepper{margin:14rpx 0 0;padding:0;width:100%;border-radius:20rpx}
.batch-summary-step .stepper-inner{display:flex;gap:0}
.batch-summary-step .stage{flex:1;justify-content:center;padding:18rpx 0;font-size:22rpx;background:transparent;color:#617468;border-radius:0}
.batch-summary-step .stage.active{color:#00864a;box-shadow:inset 0 -5rpx #00ba65}
.batch-summary-step .stage-index{display:none}
.batch-summary-step .budget-edit .field-grid{display:block}
.batch-summary-step .budget-edit .field-grid>view{display:flex;align-items:center;justify-content:space-between;min-height:86rpx;border-bottom:1px solid #edf1ee}
.batch-summary-step .budget-edit .field-label{margin:12rpx 0}
.batch-summary-step .budget-edit .compact{width:38%;height:66rpx;min-height:0;margin:0;text-align:right;font-weight:700}
.batch-summary-step .budget-edit .budget-summary{margin-top:0}
.batch-summary-step .budget-edit .budget-summary>view{padding:10rpx 0}
.batch-summary-step .budget-edit .budget-pool{border-top:12rpx solid #f3f8f5;padding-top:22rpx}
.budget-pool .brief-row{padding:16rpx 0}
.budget-pool .remaining text{color:#00874c}
.batch-summary-step .budget-edit .risk-note{padding:14rpx;margin-top:12rpx}
</style>
