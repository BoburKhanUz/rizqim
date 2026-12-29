// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_courier_earnings_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1CourierEarningsResponse _$GetV1CourierEarningsResponseFromJson(
  Map<String, dynamic> json,
) => GetV1CourierEarningsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data20.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1CourierEarningsResponseToJson(
  GetV1CourierEarningsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
