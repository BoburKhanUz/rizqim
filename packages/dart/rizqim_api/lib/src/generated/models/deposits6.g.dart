// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'deposits6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Deposits6 _$Deposits6FromJson(Map<String, dynamic> json) => Deposits6(
  taken: Taken10.fromJson(json['taken'] as Map<String, dynamic>),
  applied: Applied5.fromJson(json['applied'] as Map<String, dynamic>),
  refunded: Refunded11.fromJson(json['refunded'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Deposits6ToJson(Deposits6 instance) => <String, dynamic>{
  'taken': instance.taken,
  'applied': instance.applied,
  'refunded': instance.refunded,
};
