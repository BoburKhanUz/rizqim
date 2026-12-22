// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_reports_customers_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerReportsCustomersResponse _$GetV1OwnerReportsCustomersResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerReportsCustomersResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data200.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerReportsCustomersResponseToJson(
  GetV1OwnerReportsCustomersResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
