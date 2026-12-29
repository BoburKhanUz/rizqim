// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data226.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data226 _$Data226FromJson(Map<String, dynamic> json) => Data226(
  hallId: (json['hall_id'] as num).toInt(),
  hallName: json['hall_name'] as String,
  branchId: (json['branch_id'] as num).toInt(),
  isActive: json['is_active'] as bool,
  rates: Rates5.fromJson(json['rates'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data226ToJson(Data226 instance) => <String, dynamic>{
  'hall_id': instance.hallId,
  'hall_name': instance.hallName,
  'branch_id': instance.branchId,
  'is_active': instance.isActive,
  'rates': instance.rates,
};
