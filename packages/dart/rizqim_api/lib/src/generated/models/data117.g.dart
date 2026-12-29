// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data117.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data117 _$Data117FromJson(Map<String, dynamic> json) => Data117(
  rates: (json['rates'] as List<dynamic>)
      .map((e) => Rates2.fromJson(e as Map<String, dynamic>))
      .toList(),
  channels: json['channels'] as List<dynamic>,
);

Map<String, dynamic> _$Data117ToJson(Data117 instance) => <String, dynamic>{
  'rates': instance.rates,
  'channels': instance.channels,
};
