// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data46.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data46 _$Data46FromJson(Map<String, dynamic> json) => Data46(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  phone: json['phone'] as String?,
  telegramUsername: json['telegram_username'] as String?,
  role: json['role'] as String,
  branchId: (json['branch_id'] as num?)?.toInt(),
  courierType: json['courier_type'] as String,
);

Map<String, dynamic> _$Data46ToJson(Data46 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'phone': instance.phone,
  'telegram_username': instance.telegramUsername,
  'role': instance.role,
  'branch_id': instance.branchId,
  'courier_type': instance.courierType,
};
