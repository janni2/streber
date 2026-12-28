<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php5 based project management system  (c) 2005-2007  / www.streber-pm.org
# Distributed under the terms and conditions of the GPL as stated in lang/license.html

/**\file
 * Renders a list of attached files to an item
 *
 * included by: @render_page
 * @author     Thomas Mann
 */


/**
* provide front-end for rendering and manimpulating lists
*
* usage:
*
*    $block= new ListCommentsBlock($comments);
*    $block->render()
*
* @uses     ListFunction
* @usedby   most pages
*/
class FilesAttachedToItemBlock extends PageBlock
{
    public $item_with_attachments;

    function __construct($item)
    {
        parent::__construct(NULL);
        $this->item_with_attachments = $item;
    }


    public function __toString()
    {
        global $PH;
        global $auth;

        $files= File::getall(array('parent_item'=> $this->item_with_attachments->id));

        $list= new ListBlock_files();
        $list->reduced_header= true;
        $list->query_options['parent_item']= $this->item_with_attachments->id;
        $list->show_functions=false;

        unset($list->columns['status']);
        unset($list->columns['mimetype']);
        unset($list->columns['filesize']);
        unset($list->columns['created_by']);
        unset($list->columns['version']);
        unset($list->columns['_select_col_']);
        unset($list->columns['modified']);
        unset($list->columns['name']);
        unset($list->columns['thumbnail']);

        unset($list->block_functions['list']);
        unset($list->block_functions['grouped']);
        unset($list->functions['fileEdit']);
        unset($list->functions['filesDelete']);

        $list->title=__('Attached files');

        require_once(confGet('DIR_STREBER') . 'std/layers.inc.php');
        if(canAttachFiles($this->item_with_attachments)) {
            $list->summary= self::buildUploadForm($this->item_with_attachments);
        }
        
        $list->print_automatic($project);
        $PH->go_submit= $PH->getValidPage('filesUpload')->id;
        
        return "";
    }

    /**
    * html code to attach a new file
    */
    public static function buildUploadForm(DbProjectItem $task): string
    {
        return
            '<div class=footer_form><h3>'. __('Attach new file').'</h3>'
            .'<input type="hidden" name="parent_task" value="' .$task->id. '">'
            .'<input type="hidden" name="MAX_FILE_SIZE" value="'.confGet('FILE_UPLOAD_SIZE_MAX').'" />'
            .'<input id="userfiletask" name="userfile" type="file" size="3" accept="*" /> '
            .'<input style="margin-top:5px;margin-bottom:5px;margin-left:20px;" class="button" type="button" value="' .__('Upload'). '" data-go="filesUpload"/>'
            .'</div>';
    }
}
