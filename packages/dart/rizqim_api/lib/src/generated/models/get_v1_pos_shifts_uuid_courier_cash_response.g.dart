// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_pos_shifts_uuid_courier_cash_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1PosShiftsUuidCourierCashResponse
_$GetV1PosShiftsUuidCourierCashResponseFromJson(Map<String, dynamic> json) =>
    GetV1PosShiftsUuidCourierCashResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data546.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$GetV1PosShiftsUuidCourierCashResponseToJson(
  GetV1PosShiftsUuidCourierCashResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
