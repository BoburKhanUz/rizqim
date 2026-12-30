// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data166.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data166 _$Data166FromJson(Map<String, dynamic> json) => Data166(
  statements: json['statements'] as String,
  notCountedFrom: json['not_counted_from'] as String?,
  courierEarnings: json['courier_earnings'] as String,
);

Map<String, dynamic> _$Data166ToJson(Data166 instance) => <String, dynamic>{
  'statements': instance.statements,
  'not_counted_from': instance.notCountedFrom,
  'courier_earnings': instance.courierEarnings,
};
