<?php

/**
 * @package     QuizTools.Administrator
 * @subpackage  com_quiztools
 *
 * @copyright   (C) 2025 https://github.com/fsvblr/quiztools
 * @license     GNU General Public License version 2 or later
 */

namespace Qt\Component\Quiztools\Administrator\Controller;

use Joomla\CMS\Event\Content;
use Joomla\CMS\Event\Model;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Qt\Component\Quiztools\Administrator\Helper\QuiztoolsHelper;
use Qt\Component\Quiztools\Administrator\Model\ResultModel;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Component Controller
 *
 * @since  1.5
 */
class ResultController extends BaseController
{
    /**
     * The default view.
     *
     * @var    string
     * @since  1.6
     */
    protected $default_view = 'result';

    /**
     * Method to cancel a result display.
     *
     * @since   1.6
     */
    public function cancelQuiz()
    {
        $this->checkToken();
        $this->setRedirect(Route::_('index.php?option=com_quiztools&view=results', false));
        return true;
    }

    /**
     * Method to cancel a result display.
     *
     * @since   1.6
     */
    public function cancelQuestion()
    {
        $this->checkToken();
        $id = $this->input->getInt('id', 0);
        $this->setRedirect(Route::_('index.php?option=com_quiztools&view=result&layout=default&id=' . $id, false));
        return true;
    }

    /**
     * Generating a certificate with the user's result.
     *
     * @param int|null $result_id
     * @param string $client
     * @return bool
     * @throws \Exception
     */
    public function getCertificate($result_id = null, $client = 'administrator')
    {
        if ($client !== 'site') {
            $this->checkToken('get');
        }

        $user = $this->app->getIdentity();

        if (empty((int) $user->id) && ($client === 'site' && !$user->guest)) {
            throw new \Exception(Text::_('JGLOBAL_AUTH_ACCESS_DENIED'), 403);
        }

        $input = $this->input;

        if (empty($result_id)) {
            $result_id = $input->getInt('id', 0);
        }

        /** @var ResultModel $model */
        $model = $this->factory->createModel('Result', 'Administrator', ['ignore_request' => true]);

        $result = $model->getItem($result_id);

        $userNameArr = explode(' ', $result->user_name, 2);
        $userName = !empty($userNameArr[0]) ? $userNameArr[0] : '';
        $userSurname = !empty($userNameArr[1]) ? $userNameArr[1] : '';
        if ((float) $result->total_score > 0) {
            $userPercent = number_format(((float) $result->sum_points_received / (float) $result->total_score) * 100, 2, '.', '');
        } else {
            $userPercent = 0;
        }

        $data = [];
        $data['result_id'] = $result_id;
        $data['user_id'] = (int) $result->user_id;
        $data['certificate_id'] = (int) $result->certificate_id;
        $data['client'] = $client;
        $data['urlList'] = Route::_('index.php?option=com_quiztools&view=results', false);
        $data['urlItem'] = Route::_('index.php?option=com_quiztools&view=results', false);
        $data['shortcodes'] = [
            'name' => $userName,
            'surname' => $userSurname,
            'course' => htmlspecialchars($result->quiz_title, ENT_QUOTES, 'UTF-8'),
            'points' => $result->sum_points_received,
            'percent' => $userPercent,
            'date' => $result->start_datetime,
            'output' => 'attachment',
        ];

        $controllerCertificate = $this->factory->createController('Certificate', 'Administrator', [], $this->app, $this->input);

        if (!$controllerCertificate->generateCertificate($data)) {
            $referer = $_SERVER['HTTP_REFERER'] ?: '/';
            $this->setRedirect($referer);
            return false;
        }

        return true;
    }

    /**
     * Get a PDF-file with the result.
     *
     * @param int|null $result_id
     * @param string $client
     * @return void
     * @throws \Exception
     */
    public function getPdf($result_id = null, $client = 'administrator')
    {
        if ($client !== 'site') {
            $this->checkToken('get');
        }

        $user = $this->app->getIdentity();

        if (!($user instanceof \Joomla\CMS\User\User)) {
            throw new \Exception(Text::_('JGLOBAL_AUTH_ACCESS_DENIED'), 403);
        }

        $input = $this->input;

        if (empty($result_id)) {
            $result_id = $input->getInt('id', 0);
        }

        $lang = $this->app->getLanguage();
        $lang->load('com_quiztools', JPATH_ADMINISTRATOR);
        $lang->load('com_quiztools', JPATH_SITE);

        $pdfData = $this->generationPdf($result_id);

        if (!empty($pdfData) && \is_array($pdfData)) {
            $pdfFileName = $pdfData['pdfFileName'];
            $pdf = $pdfData['pdf']->Output('', 'S');
            @ob_end_clean();
            header("Content-type: application/pdf");
            header("Content-Length: ".strlen(ltrim($pdf)));
            header("Content-Disposition: attachment; filename=$pdfFileName");
            echo $pdf;
            jexit();
        } else {
            if ($this->app->isClient('site')) {
                return null;
            }

            $referer = $_SERVER['HTTP_REFERER'] ?: '/';
            $this->setRedirect($referer);
        }
    }

    /**
     * Generate a PDF-file with the result.
     *
     * @param int $result_id
     * @return array|null
     * @throws \Exception
     */
    private function generationPdf($result_id = null)
    {
        $input = $this->input;

        if (!$result_id) {
            $result_id = $input->getInt('id', 0);
        }

        if (!$result_id) {
            return null;
        }

        $dispatcher = $this->getDispatcher();

        // The ability to override this method to generate custom PDF reports:
        PluginHelper::importPlugin('system', null, true, $dispatcher);
        $methodOverride = new \stdClass();
        $methodOverride->resultQuizId = $result_id;
        $methodOverride->isOverride = false;
        $methodOverride = $dispatcher->dispatch(
            'onCustomResultPdfReport',
            new Model\PrepareDataEvent('onCustomResultPdfReport', [
                'context' => 'com_quiztools.custom.result.pdf.report',
                'data'    => $methodOverride,
                'subject' => new \stdClass(),
            ])
        )->getArgument('result', $methodOverride);
        if ($methodOverride->isOverride) {
            return null;
        }
        //end override

        PluginHelper::importPlugin('content', null, true, $dispatcher);
        PluginHelper::importPlugin('quiztools', null, true, $dispatcher);

        /** @var ResultModel $model */
        $model = $this->factory->createModel('Result', 'Administrator', ['ignore_request' => true]);

        // Forces the populateState() method to be called (and filling the '__state_set' property).
        // If it is called later, it will override the model's State.
        $model->getState();

        $model->setState('result.id', $result_id);
        $model->setState('result.layout', 'pdf');

        $result = $model->getItem();

        if ($result->feedback_question_pdf) {
            $quizDataForFeedback = new \stdClass();
            $quizDataForFeedback->id = $result->quiz_id;
            $quizDataForFeedback->feedback_msg_right = $result->feedback_msg_right;
            $quizDataForFeedback->feedback_msg_wrong = $result->feedback_msg_wrong;
        }

        require(__DIR__ . '/../../vendor/autoload.php');
        $pdf = new \TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

        $pdf->SetCreator(Text::_('COM_QUIZTOOLS_RESULT_PDF_DOCUMENT_CREATOR'));
        $pdf->SetAuthor(Text::_('COM_QUIZTOOLS_RESULT_PDF_DOCUMENT_AUTHOR'));
        $pdf->SetSubject(Text::_('COM_QUIZTOOLS_RESULT_PDF_DOCUMENT_SUBJECT'));
        $pdf->SetTitle(Text::_('COM_QUIZTOOLS_RESULT_PDF_DOCUMENT_TITLE'));
        $pdf->SetKeywords(Text::_('COM_QUIZTOOLS_RESULT_PDF_DOCUMENT_KEYWORDS'));

        $pdf->SetDefaultMonospacedFont(PDF_FONT_MONOSPACED);
        $pdf->SetMargins(PDF_MARGIN_LEFT, 10, PDF_MARGIN_RIGHT);
        $pdf->setPrintHeader(false);
        $pdf->SetFooterMargin(PDF_MARGIN_FOOTER);
        $pdf->SetAutoPageBreak(TRUE, PDF_MARGIN_BOTTOM);
        $pdf->setImageScale(PDF_IMAGE_SCALE_RATIO);

        $lang = $this->app->getLanguage()->getTag();

        $rtlLang = [
            'ar-AA', // Arabic (Unitag)
            'ar-SA', // Arabic (Saudi Arabia)
            'fa-IR', // Persian (Farsi)
            'ur-PK', // Urdu (Pakistan)
            'ur-IN', // Urdu (India)
            'ps-AF', // Pashto (Afghanistan)
            'syr-SY', // Syrian (Syria)
            'dv-MV', // Maldivian (Maldives)
            'yi-001', 'yi', // Yiddish (Worldwide)
            'he-IL', // Hebrew (Israel)
        ];

        $cyrillicLang = [
            // Major Slavic languages:
            'ru-RU', // Russian
            'uk-UA', // Ukrainian
            'be-BY', // Belarusian
            'bg-BG', // Bulgarian
            'sr-RS', // Serbian (Cyrillic script)
            'mk-MK', // Macedonian
            'mn-MN', // Mongolian
            // Other languages that use the Cyrillic script:
            'kk-KZ', // Kazakh
            'ky-KG', // Kyrgyz
            'tg-TJ', // Tajik
            'uz-Cyrl', // Uzbek (in Cyrillic script)
            'az-Cyrl', // Azerbaijani (in Cyrillic script)
            'tt-RU', // Tatar
            'ba-RU', // Bashkir
            'cv-RU', // Chuvash
            'ce-RU', // Chechen
        ];

        $cjk = [
            'ja-JP' => 'cid0jp', // Japanese (Japan)
            'zh-CN' => 'cid0cs', // Chinese (China)
            'zh-HK' => 'cid0ct', // Chinese (Hong Kong)
            'zh-TW' => 'cid0ct', // Chinese (Taiwan)
            'ko-KR' => 'cid0kr', // Korean
        ];

        $fontDownloadUrl = 'https://github.com/fsvblr/TCPDF-v6-fonts/archive/refs/heads/master.zip';
        $fontPath = dirname(__DIR__, 2) . '/vendor/tecnickcom/tcpdf/fonts/';
        $fontPathRel = 'administrator/components/com_quiztools/vendor/tecnickcom/tcpdf/fonts';
        $targetFont = 'helvetica';

        $isRTL = false;
        $dirAttr = '';

        if(\in_array($lang, $rtlLang) || \in_array($lang, $cyrillicLang) || array_key_exists($lang, $cjk)){
            if (\in_array($lang, $rtlLang)) {
                $isRTL = true;
                $dirAttr = 'dir="rtl"';

                $pdf->setRTL(true);
                $targetFont = 'dejavusans';
            } else if (\in_array($lang, $cyrillicLang)) {
                $targetFont = 'dejavusans';
            } else if (array_key_exists($lang, $cjk)) {
                $targetFont = $cjk[$lang];
            }

            if (file_exists($fontPath . $targetFont . '.php')) {
                $pdf->SetFont($targetFont, '', 12);
            } else {
                if ($this->app->isClient('administrator')) {
                    $msg = Text::sprintf(
                        'COM_QUIZTOOLS_RESULT_PDF_ERROR_FONT_MISSING_ADMIN',
                        $targetFont,
                        $fontDownloadUrl,
                        $fontPathRel
                    );
                    $this->app->enqueueMessage($msg, 'error');
                } else if ($this->app->isClient('site')) {
                    $this->app->enqueueMessage(Text::_('COM_QUIZTOOLS_RESULT_PDF_ERROR_FONT_MISSING_SITE'), 'warning');
                }
                return null;
            }
        } else {
            $pdf->SetFont($targetFont, '', 12);
        }

        // If a different font is needed, take it in
        // https://github.com/tecnickcom/TCPDF/tree/v6/fonts
        // (OR download fonts: https://github.com/fsvblr/TCPDF-v6-fonts/archive/refs/heads/master.zip )
        // and put it in
        // administrator/components/com_quiztools/vendor/tecnickcom/tcpdf/fonts/ .

        $pdf->AddPage();

        $html = '';
        $html .= '<table ' . $dirAttr . '>';
        $html .= '<tr>';
        $html .= '<td style="width: 30%;"><b>' . Text::_('COM_QUIZTOOLS_RESULT_PDF_QUIZ_TITLE') . ' </b></td>';
        $html .= '<td>' . ($result->quiz_title ?: '-') . '</td>';
        $html .= '</tr>';
        $html .= '<tr>';
        $html .= '<td><b>' . Text::_('COM_QUIZTOOLS_RESULT_PDF_USER_NAME') . ' </b></td>';
        $html .= '<td>' . ($result->user_name ?: '-') . '</td>';
        $html .= '</tr>';
        $html .= '<tr>';
        $html .= '<td><b>' . Text::_('COM_QUIZTOOLS_RESULT_PDF_USER_EMAIL') . ' </b></td>';
        $html .= '<td>' . ($result->user_email ?: '-') . '</td>';
        $html .= '</tr>';
        $html .= '<tr>';
        $html .= '<td><b>' . Text::_('COM_QUIZTOOLS_RESULT_PDF_DATETIME') . ' </b></td>';
        $html .= '<td>' . ($result->start_datetime_for_display ?: '-') . '</td>';
        $html .= '</tr>';
        $html .= '<tr>';
        $html .= '<td><b>' . Text::_('COM_QUIZTOOLS_RESULT_PDF_TIME_SPENT') . ' </b></td>';
        $html .= '<td>' . ($result->sum_time_spent ?: '-') . '</td>';
        $html .= '</tr>';
        $html .= '<tr>';
        $html .= '<td><b>' . Text::_('COM_QUIZTOOLS_RESULT_PDF_TOTAL_SCORE') . ' </b></td>';
        $html .= '<td>' . (!empty($result->total_score) ? number_format((float) $result->total_score, 2, '.', '') : '-') . '</td>';
        $html .= '</tr>';
        $html .= '<tr>';
        $passingScore = round((float) $result->total_score * ((float) $result->passing_score / 100 ), 2);
        $passingScore = number_format($passingScore, 2, '.', '') . ' (' . $result->passing_score . '%)';
        $html .= '<td><b>' . Text::_('COM_QUIZTOOLS_RESULT_PDF_PASSING_SCORE') . ' </b></td>';
        $html .= '<td>' . $passingScore . '</td>';
        $html .= '</tr>';
        $html .= '<tr>';
        $userPercent = 0;
        if (!empty($result->total_score)) {
            $userPercent = round(((float) $result->sum_points_received / (float) $result->total_score) * 100, 2);
        }
        $txt = !empty($result->sum_points_received)
            ? number_format((float) $result->sum_points_received, 2, '.', '') . ' (' . $userPercent . '%)'
            : '-';
        $html .= '<td><b>' . Text::_('COM_QUIZTOOLS_RESULT_PDF_USER_SCORE') . ' </b></td>';
        $html .= '<td>' . $txt . '</td>';
        $html .= '</tr>';

        $html .= '<tr>';
        $html .= '<td><b>' . Text::_('COM_QUIZTOOLS_RESULT_PDF_RESULT') . ' </b></td>';
        $html .= '<td>' . ($result->passed ? Text::_('COM_QUIZTOOLS_RESULT_PDF_RESULT_PASSED') : Text::_('COM_QUIZTOOLS_RESULT_PDF_RESULT_FAILED')) . '</td>';
        $html .= '</tr>';
        $html .= '</table>';

        if ($result->results_by_categories) {
            $html .= '<table ' . $dirAttr . '>';
            $html .= '<tr><td>&nbsp;</td><td>&nbsp;</td></tr>';
            $html .= '<tr><td style="width: 50%;"><b>' . Text::_('COM_QUIZTOOLS_RESULT_PDF_BY_CATEGORIES_TITLE') . ' </b></td><td>&nbsp;</td></tr>';
            if (!empty($result->byCategories))  {
                foreach ($result->byCategories as $categoryTitle => $category) {
                    $html .= '<tr>';
                    $html .= '<td><b>' . $categoryTitle . ' </b></td>';
                    $html .= '<td>' . $category['userScore'] .
                        ' ' . Text::_('COM_QUIZTOOLS_RESULT_PDF_BY_CATEGORIES_OUT_OF') .
                        ' ' . $category['totalScore'] .
                        ' (' . $category['userPercent'] . '%)</td>';
                    $html .= '</tr>';
                }
            }
            $html .= '<tr><td>&nbsp;</td><td>&nbsp;</td></tr>';
            $html .= '</table>';
        }

        if (!empty($result->results_questions)) {
            $i = 1;
            foreach ($result->results_questions as $question) {
                // Call 'onQuestionOptionsGetPdfData' BEFORE output the question text.
                // So that the plugin can change the question text.
                if (!empty($question->results)) {
                    $question->withFeedback = (bool) $result->feedback_question_pdf;
                    if ($question->withFeedback) {
                        $question->quizDataForFeedback = $quizDataForFeedback;
                    }

                    $question->isRTL = $isRTL;

                    // Get question's options HTML for PDF:
                    $question = $dispatcher->dispatch(
                        'onQuestionOptionsGetPdfData',
                        new Model\PrepareDataEvent('onQuestionOptionsGetPdfData', [
                            'context' => 'com_quiztools.question.options.pdfData',
                            'data' => $question,
                            'subject' => new \stdClass(),
                        ])
                    )->getArgument('result', $question);
                }

                if ($isRTL) {
                    $html .= '<p><b>' . Text::_('PLG_QUIZTOOLS_QUESTION_TYPE_' . strtoupper($question->type) . '_NAME')
                         . ' [' . $question->points_received . '/' . $question->total_points . '] ' . $i . '</b></p>';
                } else {
                    $html .= '<p><b>' . $i . '. [' . $question->points_received . '/' . $question->total_points . '] ' .
                        Text::_('PLG_QUIZTOOLS_QUESTION_TYPE_' . strtoupper($question->type) . '_NAME') . '</b></p>';
                }

                $html .= '<div>' . $question->text . '</div>';

                if (!empty($question->results)) {
                    if (!empty($question->pdfOptions)) {
                        $html .= $question->pdfOptions;
                    }

                    if (!empty($question->pdfSvg['svg'])) {
                        $html = QuiztoolsHelper::cleanHtml($html);
                        $pdf->writeHTML($html);
                        $html = '';

                        $svgWidth = 100;
                        $svgHeight = $svgWidth / $question->pdfSvg['imageRatio'];
                        $svgCodeForPdf = $question->pdfSvg['svg'];

                        // We check whether the SVG fits on the current page, including the margin.
                        // If there's not enough space, we force the page to wrap BEFORE fixing the coordinates.
                        if (($pdf->GetY() + $svgHeight + 10) > ($pdf->getPageHeight() - $pdf->getBreakMargin())) {
                            $pdf->AddPage();
                        }

                        // And only now we fix the exact and final coordinates.
                        $currentX = $pdf->GetX();
                        if ($isRTL) {
                            $currentX = $pdf->GetAbsX();
                        }
                        $currentY = $pdf->GetY();

                        $hasEmbeddedImage = preg_match('/<image[^>]*+>/i', $svgCodeForPdf);
                        if ($hasEmbeddedImage) {
                            $svgCodeForPdf = preg_replace('/<image[^>]*+>/i', '', $svgCodeForPdf);

                            // Temporarily disable auto-break so that Image() doesn't jump to a new page.
                            $autoPageBreak = $pdf->getAutoPageBreak();
                            $bMargin = $pdf->getBreakMargin();
                            $pdf->SetAutoPageBreak(false, $bMargin);

                            // Drawing a raster
                            $pdf->Image(
                                $question->pdfSvg['imagePath'], $currentX, $currentY, $svgWidth, $svgHeight,
                                '', '', '', false, 300, '', false, false, 0, false, false, false
                            );

                            // Reverting the auto-break settings back.
                            $pdf->SetAutoPageBreak($autoPageBreak, $bMargin);
                        }

                        if ($isRTL) {
                            $svgCodeForPdf = preg_replace_callback(
                                '/<text\b[^>]*>/i',
                                function ($matches) {
                                    // We are looking for `dx="-number"` (accounting for potential spaces, single/double quotes, and decimal fractions):
                                    return preg_replace('/(\bdx\s*=\s*["\'])\s*-\s*([0-9.]+)/i', '$1$2', $matches[0]);
                                },
                                $svgCodeForPdf
                            );
                        }

                        // Draw the SVG strictly on top at the same coordinates.
                        $pdf->ImageSVG('@' . $svgCodeForPdf, $currentX, $currentY, $svgWidth, $svgHeight);

                        // We reset the pointer down and return X to the beginning of the row.
                        $pdf->SetXY($currentX, $currentY + $svgHeight + 10);
                    }

                    if (!empty($question->pdfResume)) {
                        $html .= $question->pdfResume;
                    }

                    if (!empty($question->pdfFeedback)) {
                        $html .= $question->pdfFeedback;
                    }
                }

                $i++;
            }
        }

        $html = QuiztoolsHelper::cleanHtml($html);
        $pdf->writeHTML($html);

        $pdf->lastPage();

        $pdfFileName = $result->quiz_title . '_' . $result->user_name . '_' . $result->start_datetime_for_display . '.pdf';
        $pdfFileName = preg_replace('/\s+/', '_', $pdfFileName);

        // Possibility to change the PDF-file name via the content plugin.
        // Note: the "text" property is processed by other content plugins.
        $changed = false;
        if (!isset($result->text)) {
            $result->text = $pdfFileName;
            $changed = true;
        }
        $pdfFileName = $dispatcher->dispatch(
            'onContentPrepare',
            new Content\ContentPrepareEvent('onContentPrepare', [
                'context' => 'com_quiztools.pdf.fileName',
                'subject' => $result,
                'params'  => new \stdClass(),
                'page'    => 0,
            ])
        )->getArgument('result', $result)->text;
        if (isset($result->text) && $changed) {
            unset($result->text);
        }
        // end

        $pdfFileName = preg_replace('/[&"\'<>]/', '', $pdfFileName); // characters from htmlspecialchars

        return ['pdf' => $pdf, 'pdfFileName' => $pdfFileName];
    }
}
