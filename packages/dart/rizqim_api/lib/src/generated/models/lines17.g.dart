// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines17.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines17 _$Lines17FromJson(Map<String, dynamic> json) => Lines17(
  staffId: (json['staff_id'] as num?)?.toInt(),
  name: json['name'] as String?,
  role: json['role'] as String?,
  basis: json['basis'] as String,
  amount: json['amount'] as String,
);

Map<String, dynamic> _$Lines17ToJson(Lines17 instance) => <String, dynamic>{
  'staff_id': instance.staffId,
  'name': instance.name,
  'role': instance.role,
  'basis': instance.basis,
  'amount': instance.amount,
};
