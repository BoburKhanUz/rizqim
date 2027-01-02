// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data150.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data150 _$Data150FromJson(Map<String, dynamic> json) => Data150(
  rates: (json['rates'] as List<dynamic>)
      .map((e) => Rates2.fromJson(e as Map<String, dynamic>))
      .toList(),
  channels: json['channels'] as List<dynamic>,
);

Map<String, dynamic> _$Data150ToJson(Data150 instance) => <String, dynamic>{
  'rates': instance.rates,
  'channels': instance.channels,
};
