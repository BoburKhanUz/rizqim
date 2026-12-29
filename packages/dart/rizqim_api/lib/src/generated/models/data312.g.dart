// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data312.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data312 _$Data312FromJson(Map<String, dynamic> json) => Data312(
  userId: (json['user_id'] as num).toInt(),
  staffCode: json['staff_code'] as String?,
  pinSetAt: json['pin_set_at'] as String?,
);

Map<String, dynamic> _$Data312ToJson(Data312 instance) => <String, dynamic>{
  'user_id': instance.userId,
  'staff_code': instance.staffCode,
  'pin_set_at': instance.pinSetAt,
};
