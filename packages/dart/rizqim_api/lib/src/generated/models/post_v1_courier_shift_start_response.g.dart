// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_courier_shift_start_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1CourierShiftStartResponse _$PostV1CourierShiftStartResponseFromJson(
  Map<String, dynamic> json,
) => PostV1CourierShiftStartResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data22.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1CourierShiftStartResponseToJson(
  PostV1CourierShiftStartResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
