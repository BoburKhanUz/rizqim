// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data317.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data317 _$Data317FromJson(Map<String, dynamic> json) => Data317(
  userId: (json['user_id'] as num).toInt(),
  staffCode: json['staff_code'] as String?,
  pinSetAt: json['pin_set_at'] as String?,
);

Map<String, dynamic> _$Data317ToJson(Data317 instance) => <String, dynamic>{
  'user_id': instance.userId,
  'staff_code': instance.staffCode,
  'pin_set_at': instance.pinSetAt,
};
