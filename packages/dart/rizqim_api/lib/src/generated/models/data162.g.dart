// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data162.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data162 _$Data162FromJson(Map<String, dynamic> json) => Data162(
  statements: json['statements'] as String,
  notCountedFrom: json['not_counted_from'] as String?,
  courierEarnings: json['courier_earnings'] as String,
);

Map<String, dynamic> _$Data162ToJson(Data162 instance) => <String, dynamic>{
  'statements': instance.statements,
  'not_counted_from': instance.notCountedFrom,
  'courier_earnings': instance.courierEarnings,
};
