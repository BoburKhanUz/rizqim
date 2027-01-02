// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_dispatch_earnings_courier_id_unpaid_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1DispatchEarningsCourierIdUnpaidResponse
_$PostV1DispatchEarningsCourierIdUnpaidResponseFromJson(
  Map<String, dynamic> json,
) => PostV1DispatchEarningsCourierIdUnpaidResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data73.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1DispatchEarningsCourierIdUnpaidResponseToJson(
  PostV1DispatchEarningsCourierIdUnpaidResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
