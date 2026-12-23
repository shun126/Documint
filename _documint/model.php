<?php

////////////////////////////////////////////////////////////////////////////////
/*
Page information class.
*/
class PageInfomation
{
	private $title;
	private $networkPath;
	private $filePath;
	private $outputFilePath;
	private $categories;
	private $sourceRelativePath;

	public function __construct($title, $networkPath, $filePath, $outputFilePath, $categories, $sourceRelativePath = NULL)
	{
		$this->title = $title;
		$this->networkPath = $networkPath;
		$this->filePath = $filePath;
		$this->outputFilePath = $outputFilePath;
		$this->categories = $categories;
		$this->sourceRelativePath = $sourceRelativePath;
	}

	public function getTitle()
	{
		return $this->title;
	}

	/*
	Get the URL path of the page. File names in it are already URL-encoded.
	*/
	public function getNetworkPath()
	{
		return $this->networkPath;
	}

	public function getFilePath()
	{
		return $this->filePath;
	}

	public function getOutputFilePath()
	{
		return $this->outputFilePath;
	}

	public function getCategories()
	{
		return $this->categories;
	}

	public function getSourceRelativePath()
	{
		return $this->sourceRelativePath;
	}
};
