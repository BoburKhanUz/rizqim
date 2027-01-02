// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_dispatch_cash_courier_id_shortage_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1DispatchCashCourierIdShortageResponse
_$PostV1DispatchCashCourierIdShortageResponseFromJson(
  Map<String, dynamic> json,
) => PostV1DispatchCashCourierIdShortageResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data43.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1DispatchCashCourierIdShortageResponseToJson(
  PostV1DispatchCashCourierIdShortageResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
