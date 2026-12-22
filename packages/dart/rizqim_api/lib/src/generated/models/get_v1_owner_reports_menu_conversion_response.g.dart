// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_reports_menu_conversion_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerReportsMenuConversionResponse
_$GetV1OwnerReportsMenuConversionResponseFromJson(Map<String, dynamic> json) =>
    GetV1OwnerReportsMenuConversionResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data225.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$GetV1OwnerReportsMenuConversionResponseToJson(
  GetV1OwnerReportsMenuConversionResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
