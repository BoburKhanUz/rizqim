// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data112.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data112 _$Data112FromJson(Map<String, dynamic> json) => Data112(
  rates: (json['rates'] as List<dynamic>)
      .map((e) => Rates.fromJson(e as Map<String, dynamic>))
      .toList(),
  channels: json['channels'] as List<dynamic>,
);

Map<String, dynamic> _$Data112ToJson(Data112 instance) => <String, dynamic>{
  'rates': instance.rates,
  'channels': instance.channels,
};
