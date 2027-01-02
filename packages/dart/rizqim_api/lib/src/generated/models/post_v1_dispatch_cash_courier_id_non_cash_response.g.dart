// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_dispatch_cash_courier_id_non_cash_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1DispatchCashCourierIdNonCashResponse
_$PostV1DispatchCashCourierIdNonCashResponseFromJson(
  Map<String, dynamic> json,
) => PostV1DispatchCashCourierIdNonCashResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data58.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1DispatchCashCourierIdNonCashResponseToJson(
  PostV1DispatchCashCourierIdNonCashResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
