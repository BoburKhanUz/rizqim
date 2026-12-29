// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_dispatch_earnings_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1DispatchEarningsResponse _$GetV1DispatchEarningsResponseFromJson(
  Map<String, dynamic> json,
) => GetV1DispatchEarningsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data52.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1DispatchEarningsResponseToJson(
  GetV1DispatchEarningsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
