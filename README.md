# FlightPath - Academic Advising and Student Success

FlightPath is an enterprise-level, web-based academic advising and student success platform.
See videos and screenshots at: https://flightpathacademics.com


## Professional hosting and support

FlightPath Academics offers professional hosting and support, as well as
exclusive features for FlightPath not found in this community edition.

Visit https://flightpathacademics.com for more information. 


## Minimum Requirements

FlightPath requires a web server (Linux recommended) configured with the following:

 * Apache 2.4+ or Nginx
 * MySQL 8.0+ or MariaDB 10.4+
 * PHP 8.2+
	* PHP extensions: curl, dom, fileinfo, gd, mbstring, openssl, pdo_mysql
 * 2GB RAM 
	* PHP memory_limit at least 512M, 1024M or higher recommended
	* PHP upload_max_filesize at least 10M recommended, so users can upload photos from their phones
	* To upload user pictures, gd must support WebP. The exif extension is recommended, so photos are turned the right way


To use FlightPath as an end-user, the following is required: 

 * Computer/tablet/phone capable of running a modern and updated web browser
	* eg, Chrome, Firefox, Edge, etc
	* JavaScript must be enabled
 * At least 4GB system memory for computers/laptops
 

## Server Security Recommendations

For production installations, we recommend following standard server security
practices, including HTTPS, regular software updates, appropriate file permissions,
firewall protection, and regular backups.

We also recommend considering **Fail2ban** or an equivalent security tool to
help protect against automated vulnerability scanning and repeated suspicious
requests. Our [Server Security Recommendations](https://getflightpath.com/node/13576)
guide includes step-by-step instructions for installing and configuring Fail2ban
on Ubuntu with Apache, along with other server security recommendations.

Fail2ban is optional and operates at the server level, independently of FlightPath.

	
## Important Notice

Please read the COPYRIGHT.txt and LICENSE.txt files for
important information as to what you may and may not do with
FlightPath's source code.

Your use of FlightPath means you have read both the COPYRIGHT.txt
and LICENSE.txt files and agree to act according to the requirements
explained within in regards to FlightPath and any related modules,
documentation, etc.



## Problems with Installation?

See: https://getflightpath.com/node/6
or contact https://flightpathacademics.com/contact/


## History and Credits

FlightPath was originally created at the University of Louisiana at Monroe
(http://www.ulm.edu), before being released as an open-source project (under the GNU GPL v3).

Some icons used by FlightPath are part of the Silk icon set, created by Mark James,
and licensed under the Creative Commons Attribution 2.5 License.
For more details: https://github.com/markjames/famfamfam-silk-icons

