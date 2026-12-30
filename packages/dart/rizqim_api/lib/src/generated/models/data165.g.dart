// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data165.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data165 _$Data165FromJson(Map<String, dynamic> json) => Data165(
  statements: json['statements'] as String,
  notCountedFrom: json['not_counted_from'] as String?,
  courierEarnings: json['courier_earnings'] as String,
);

Map<String, dynamic> _$Data165ToJson(Data165 instance) => <String, dynamic>{
  'statements': instance.statements,
  'not_counted_from': instance.notCountedFrom,
  'courier_earnings': instance.courierEarnings,
};
