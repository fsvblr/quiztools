<?php

/**
 * @package     QuizTools.Site
 * @subpackage  com_quiztools
 *
 * @copyright   (C) 2025 https://github.com/fsvblr/quiztools
 * @license     GNU General Public License version 2 or later
 */

namespace Qt\Component\Quiztools\Site\Controller;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Qt\Component\Quiztools\Site\Helper\RouteHelper;

/**
 * Results list controller class.
 *
 * @since  1.6
 */
class ResultController extends BaseController
{
    /**
     * Get a PDF-file with the result.
     *
     * @return bool
     * @throws \Exception
     */
    public function getPdf()
    {
        $input = $this->input;

        // Perhaps for future development? For example, an email with a link. =>
        // The ability to copy and send a link to a PDF-report to a third party, with "&invite=1" appended to it.
        $invite = $input->getInt('invite', 0);
        if (!$invite) {
            $this->checkToken('get');
        }

        $resultId = $input->getInt('id', 0);
        $token = $input->getString('token');

        $isAccess = HTMLHelper::getServiceRegistry()->getService('quiztoolsaccess')->checkResultToken($resultId, $token);

        if (empty($isAccess)) {
            $this->setRedirect(
                Route::_(RouteHelper::getResultsRoute(), false),
                Text::_('COM_QUIZTOOLS_RESULT_ERROR_ACCESS_TO_RESULT_BY_TOKEN'),
                'warning'
            );

            return false;
        }

        $adminResultController = $this->factory->createController('Result', 'Administrator', [], $this->app, $this->input);
        $getPdf = $adminResultController->getPdf($resultId, 'site');

        if (!$getPdf) {
            $this->setRedirect(Route::_(RouteHelper::getResultsRoute(), false));
        }

        return true;
    }

    /**
     * Generating a certificate with the user's result.
     *
     * @return bool
     * @throws \Exception
     */
    public function getCertificate()
    {
        $input = $this->input;

        // Perhaps for future development? For example, an email with a link. =>
        // The ability to copy and send a link to a certificate to a third party, with "&invite=1" appended to it.
        $invite = $input->getInt('invite', 0);
        if (!$invite) {
            $this->checkToken('get');
        }

        $resultId = $input->getInt('id', 0);
        $token = $input->getString('token');

        $isAccess = HTMLHelper::getServiceRegistry()->getService('quiztoolsaccess')->checkResultToken($resultId, $token);

        if (empty($isAccess)) {
            $this->setRedirect(
                Route::_(RouteHelper::getResultsRoute(), false),
                Text::_('COM_QUIZTOOLS_RESULT_ERROR_ACCESS_TO_RESULT_BY_TOKEN'),
                'warning'
            );

            return false;
        }

        $lang = $this->app->getLanguage();
        $lang->load('com_quiztools', JPATH_ADMINISTRATOR);

        $adminResultController = $this->factory->createController('Result', 'Administrator', [], $this->app, $this->input);
        $adminResultController->getCertificate($resultId, 'site');

        return true;
    }
}
