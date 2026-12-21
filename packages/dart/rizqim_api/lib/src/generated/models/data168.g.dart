// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data168.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data168 _$Data168FromJson(Map<String, dynamic> json) => Data168(
  poolPeriod: json['pool_period'] as String,
  distributions: (json['distributions'] as List<dynamic>)
      .map((e) => Distributions2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data168ToJson(Data168 instance) => <String, dynamic>{
  'pool_period': instance.poolPeriod,
  'distributions': instance.distributions,
};
