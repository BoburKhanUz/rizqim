// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'put_v1_pos_shifts_uuid_opening_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PutV1PosShiftsUuidOpeningResponse _$PutV1PosShiftsUuidOpeningResponseFromJson(
  Map<String, dynamic> json,
) => PutV1PosShiftsUuidOpeningResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data513.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PutV1PosShiftsUuidOpeningResponseToJson(
  PutV1PosShiftsUuidOpeningResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
