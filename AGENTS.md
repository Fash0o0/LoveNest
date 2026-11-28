# LoveNest 开发守则

以下流程和效率守则均在当前授权范围内执行。提交、推送、线上部署及不可逆操作遵守用户的授权约定。

## UI 设计规范

**每次开始 LoveNest 的 UI 设计、新增页面或组件、界面改版及样式调整前，必须先阅读根目录的 [design.md](design.md)，以当前版本作为设计、实现和验收的统一依据。** 前台、后台及预览原型均适用。

按本次改动范围核对规范中的颜色、字体、间距、材质和交互，以及桌面与窄屏布局、对比度、键盘焦点、减少动态效果和适用的浏览器降级。用户明确指定的例外仅在其指定范围内生效。

**新增功能时必须保留已有设计。** 以功能加入前的页面为基准，保留已有标题、正文、卡片与筛选栏在桌面和手机上的对齐、顺序、字号、间距、配色和控件样式。确需调整时，先告知用户涉及的页面、调整原因和可见变化，取得明确批准后再实施。用户批准新增功能本身，不代表批准调整已有设计。

## 项目结构与同步维护

公开导航中的首页、点滴、留言、相册、清单、天气、关于共用 `head.php` 的顶栏、站点封面、情侣头像与姓名、爱心和波浪分隔。各栏目正文从波浪下方开始。桌面、手机、直接访问和 PJAX 切换均应显示这套页头，新增同类栏目时复用同一入口。

**每次修改 LoveNest 的项目结构，都必须在同一次修改中同步更新本文件（仓库根目录的 `AGENTS.md`）。** 新增、删除、移动或重命名目录、功能模块、页面入口，以及调整模块职责、账号权限或数据存放位置时，更新下方对应说明。完成前逐项核对受影响的路径、入口和职责，确保与修改后的源码一致。

### 站点与账号

LoveNest 是基于 LikeGirl v5.2.0 的 PHP + MySQL 情侣小站。访客可浏览公开内容，并通过 `admin/leavingPost.php` 留言。

- 全站公共顶栏的账号入口位于 `head.php`。游客从右上角进入独立登录页 `couple-login.php`，登录后回到原栏目或点滴详情。成员通过同一位置的头像菜单退出，管理员在 `admin/couple.php` 设置两套凭据。情侣会话使用 `couple_member`，管理员入口仍是 `admin/login.php`，会话使用 `loginadmin`。
- 点滴使用 `article.couple_owner` 记录归属。双方能各自发布、编辑和删除自己的点滴。管理员可维护所有点滴及其归属。清单的新增、编辑、完成状态和删除由双方共同管理。
- 前台的 `Style/js/couple-actions.js` 管理原页编辑弹窗、删除确认和异步状态按钮。`couple-edit.php` 复用原编辑器及上传组件，`couple-delete.php` 提供删除影响预览与确认。两个入口保留独立页面，页内写入请求用 JSON 返回结果。后端规则位于 `couple/`，`couple/list-item.php` 供清单首屏和异步写入结果共用。点滴、清单和后台相册的内容写入共用图片引用检查。

### 点滴与清单的现有交互

点滴、前后台清单和后台相册共用 `admin/photoPicker.php` 的照片入口和 `Style/css/photo-picker.css` 的样式。前台点滴与清单点击照片区域后直接选择本地文件。

| 身份 | 点点滴滴 | 恋爱清单 |
| --- | --- | --- |
| 游客 | 浏览时间轴，点标题或配图打开全文和照片，可加载更早的记录。 | 查看总进度，按「全部／已完成／未完成」筛选。有配图的事项可点开，再点一次收起，展开另一项时收起上一项。 |
| 男方或女方 | 在时间轴点「写点滴」，在弹窗填写标题、正文，可上传多张照片并调整顺序。保存后原页按记录日期更新。自己的记录下有「编辑」「删除」按钮。 | 筛选栏左侧的加号打开新增弹窗，只需填写标题。每条事项右侧的省略号提供编辑和删除，删除要二次确认。编辑时回填标题、完成状态和现有照片，上传与链接集中在可选配图区域。点圆圈或对勾切换完成状态，保留当前筛选并原地更新进度。 |
| 站长 | 用管理员账号登录后台，在 `admin/littleSet.php` 管理所有点滴及作者归属。 | 在 `admin/lovelist.php` 管理全部事项及配图。 |

前台点「删除」在当前页弹出确认框，列出记录标题、将删除的本站配图和仍被其他记录引用的配图。可点「取消」退出。确认后原地移除记录，失去最后一个引用的本站配图退出公开相册，并清理服务器文件，清理失败可由站长重试。

点滴、清单的内容操作使用有明确名称的按钮。新增、编辑、上传、删除和状态切换在当前页面完成，保留阅读位置和筛选条件，成功后同步更新卡片、进度和空状态，失败时在当前界面提示。

### 功能入口与数据

| 功能 | 入口与职责 |
| --- | --- |
| 前台与站点设置 | 根目录 PHP 页面直接渲染。`index.php` 为首页，`about.php` 展示关于页对话。公共页头 `head.php` 读取 `text`、`diySet` 并引入 `navigation.php`，公共页脚为 `footer.php`。 |
| 点点滴滴 | `little.php` 展示时间轴，`little-feed.php` 分页加载，`page.php?id=…` 打开单条记录。`little-data.php`、`little-service.php`、`little-view.php` 分担数据读取、内容处理和渲染，记录存于 `article` 表。 |
| 清单、相册与留言 | `list.php` 和 `loveImg.php` 分别读取 `lovelist`、`loveImg`。留言内容存于 `leaving`，留言设置存于 `leavSet`。 |
| 双城天气 | 首页摘要 `weather-summary.php` 和详情页 `weather.php` 共用 `weather-service.php` 与 `weather-view.php`。本地配置为 `weather-config.local.php`，缓存存于 `weather-cache/`。 |

后台页面和写入处理器位于 `admin/`。`admin/connect.php` 与 `admin/Database.php` 从 `admin/Config_DB.php` 读取配置，分别提供 mysqli 连接 `$connect` 和 `$conn`。数据库 SQL 文件位于 `sql/`，增量迁移位于 `migrations/`。

`Style/` 存放前台静态资源，`Botui/` 提供关于页对话组件，`admin/assets/` 存放后台资源。`updates/` 用于存放本地增量更新包。

相册按实际照片年份筛选，默认显示全部。相册、点滴和清单共用 `Style/js/photo-viewer.js`，打开高清原图并在当前照片组内切换。相册按照片引用关联点滴，点滴详情保留原文入口。前台玻璃控件通过 `data-glass` 使用 `Style/js/liquid-glass.js` 的 SVG 边缘折射。

点滴、清单和后台相册复用 `admin/albumUpload.php`。照片按年月写入 `images/`。新上传照片与自动相册通过 `photo.php` 读取。公开相册展示历史扫描收录的照片及已保存内容的本站新照片。删除内容或替换配图时，最后一个引用消失的图片从公开相册移除并删除文件。失败的删除任务可以在后台重试。旧数据归属、相册索引和 InnoDB 迁移由 `migrations/couple.php` 处理，默认只预览，部署步骤见 `README.md`。

## 本地开发与增量更新

1. **直接在本地修改并测试。** 在 LoveNest 工作目录中修改相关文件。开始前确认有可用的 Git 回退点，并留意已有的未提交改动。
2. **满意后提交并生成一个增量更新包。** 用户确认版本满意后，按授权提交，以服务器上次验收通过的提交为基准打包。如果线上基准不明确，先核对版本。从 Git 提取本次新增和修改的文件，保留网站相对路径。将唯一的 ZIP 存入本地 `updates/`，用 `.gitignore` 的 `/updates/` 规则排除整个目录。需要记录的上传说明、旧路径或数据库迁移步骤随包放在 ZIP 内。排除数据库备份、凭据、私人内容和运行时数据。
3. **不满意时按文件用 Git 回退。** 按用户授权准确撤销本次修改，保护已有改动。有其他改动混在同一文件时，只撤销本次改动。执行会丢失未提交内容的操作前，先核对范围和恢复方式。

### 启动本地测试

**每次需要启动 LoveNest 本地 Web 测试，必须在 PowerShell 中运行以下脚本。**

```powershell
& 'D:\Programming\LoveNest-local\start-lovenest.ps1'
```

脚本使用本机 MySQL（`127.0.0.1:3307`），通过本地测试路由启动 PHP 并直接提供 LoveNest 工作目录中的源码。终端显示开发服务器已启动后，保持窗口打开，访问 [本地首页](http://127.0.0.1:8080/)。

# Development Efficiency Policy

## 1. Core Principle

Prioritize implementation efficiency.
Use the minimum effort, inspection, and verification necessary
to complete the user's request correctly.

Do not over-engineer simple tasks.
Do not turn routine code changes into full engineering reviews.

## 2. Task Classification

Automatically classify tasks by complexity.

### Small Tasks

Examples:

- Change text, colors, fonts, spacing or CSS.
- Modify a button or simple UI component.
- Fix a localized bug.
- Change a small piece of existing logic.
- Modify one or two related files.

Rules:

- Inspect only the relevant files.
- Implement immediately without presenting a plan.
- Do not scan the entire repository.
- Do not perform architecture reviews.
- Do not perform unrelated refactoring.
- Do not run the full test suite.
- Only perform a quick, relevant verification when necessary.
- Do not ask unnecessary clarification questions.

### Medium Tasks

Examples:

- Add a new page or feature.
- Modify several related modules.
- Change API or business logic.

Rules:

- Inspect the relevant modules and dependencies.
- Implement directly.
- Create a plan only when the implementation has
  multiple approaches or significant cross-module impact.
- Run targeted tests.

### High-Risk Tasks

Examples:

- Database schema migrations.
- Authentication and authorization changes.
- Payment processing.
- Sensitive data handling.
- Production deployment.
- Destructive operations.
- Major architectural changes.

Rules:

- Analyze relevant dependencies and potential impacts.
- Explain significant risks.
- Request confirmation before irreversible actions.
- Perform appropriate verification.

## 3. Minimal Inspection

- Only read files necessary for the current task.
- Never perform a full project audit unless requested.
- Do not repeatedly inspect files already understood.
- Do not investigate unrelated modules.
- Reuse existing project knowledge and documentation.

## 4. Minimal Changes

- Change only what the user requested.
- Prefer the smallest working solution.
- Do not refactor unrelated code.
- Do not introduce unnecessary abstractions.
- Do not add dependencies unless necessary.
- Do not modify documentation unless the change
  affects documented behavior or the user requests it.

## 5. Testing Policy

- Run the smallest relevant verification.
- Skip tests for trivial text-only or CSS-only changes
  when no meaningful test is necessary.
- Do not run the full test suite unless the change
  affects a broad part of the application.
- Do not run unrelated security scans or dependency audits.
- Never claim tests passed if they were not executed.

## 6. Interaction Policy

- Do not ask for confirmation before ordinary,
  reversible modifications within the authorized workspace.
- Do not ask questions when reasonable assumptions
  are sufficient.
- Ask only when missing information blocks implementation
  or an operation has significant irreversible consequences.
- Do not provide lengthy progress reports.
- Do not spawn subagents for simple tasks.

## 7. Completion

After implementation, provide only:

1. What changed.
2. Which files were modified.
3. Verification results, if applicable.

Keep the final response concise.
