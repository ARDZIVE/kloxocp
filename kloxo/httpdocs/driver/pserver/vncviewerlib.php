<?php 

class vncviewer extends lxclass {

static $__desc = array("", "", "VNC_client");
static $__desc_nname = array("", "", "VNC_client");

static $__acdesc_show = array("", "",  "VNC_client");


function get() {}
function write() {}


function showRawPrint($subaction = null)
{
	print("<p>The VNC Java applet was removed. Use SSH Terminal for console access.</p>");
}

static function initThisObjectRule($parent, $class, $name = null) { return "sshclient"; }

static function initThisObject($parent, $class, $name = null) { return "sshclient"; }


}
