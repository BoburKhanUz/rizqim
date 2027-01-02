// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_dispatch_earnings_courier_id_paid_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1DispatchEarningsCourierIdPaidResponse
_$PostV1DispatchEarningsCourierIdPaidResponseFromJson(
  Map<String, dynamic> json,
) => PostV1DispatchEarningsCourierIdPaidResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data72.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1DispatchEarningsCourierIdPaidResponseToJson(
  PostV1DispatchEarningsCourierIdPaidResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
