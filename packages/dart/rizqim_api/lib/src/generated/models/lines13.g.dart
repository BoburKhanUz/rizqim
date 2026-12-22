// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines13.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines13 _$Lines13FromJson(Map<String, dynamic> json) => Lines13(
  staffId: (json['staff_id'] as num?)?.toInt(),
  name: json['name'] as String?,
  role: json['role'] as String?,
  basis: json['basis'] as String,
  amount: json['amount'] as String,
);

Map<String, dynamic> _$Lines13ToJson(Lines13 instance) => <String, dynamic>{
  'staff_id': instance.staffId,
  'name': instance.name,
  'role': instance.role,
  'basis': instance.basis,
  'amount': instance.amount,
};
