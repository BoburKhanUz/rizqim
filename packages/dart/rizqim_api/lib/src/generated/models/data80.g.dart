// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data80.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data80 _$Data80FromJson(Map<String, dynamic> json) => Data80(
  rates: (json['rates'] as List<dynamic>)
      .map((e) => Rates2.fromJson(e as Map<String, dynamic>))
      .toList(),
  channels: json['channels'] as List<dynamic>,
);

Map<String, dynamic> _$Data80ToJson(Data80 instance) => <String, dynamic>{
  'rates': instance.rates,
  'channels': instance.channels,
};
