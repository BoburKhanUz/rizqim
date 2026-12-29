// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data161.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data161 _$Data161FromJson(Map<String, dynamic> json) => Data161(
  statements: json['statements'] as String,
  notCountedFrom: json['not_counted_from'] as String?,
  courierEarnings: json['courier_earnings'] as String,
);

Map<String, dynamic> _$Data161ToJson(Data161 instance) => <String, dynamic>{
  'statements': instance.statements,
  'not_counted_from': instance.notCountedFrom,
  'courier_earnings': instance.courierEarnings,
};
