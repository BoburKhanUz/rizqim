// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data103.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data103 _$Data103FromJson(Map<String, dynamic> json) => Data103(
  rates: (json['rates'] as List<dynamic>)
      .map((e) => Rates.fromJson(e as Map<String, dynamic>))
      .toList(),
  channels: json['channels'] as List<dynamic>,
);

Map<String, dynamic> _$Data103ToJson(Data103 instance) => <String, dynamic>{
  'rates': instance.rates,
  'channels': instance.channels,
};
