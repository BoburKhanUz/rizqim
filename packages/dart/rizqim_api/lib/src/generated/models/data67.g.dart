// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data67.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data67 _$Data67FromJson(Map<String, dynamic> json) => Data67(
  rates: (json['rates'] as List<dynamic>)
      .map((e) => Rates.fromJson(e as Map<String, dynamic>))
      .toList(),
  channels: json['channels'] as List<dynamic>,
);

Map<String, dynamic> _$Data67ToJson(Data67 instance) => <String, dynamic>{
  'rates': instance.rates,
  'channels': instance.channels,
};
