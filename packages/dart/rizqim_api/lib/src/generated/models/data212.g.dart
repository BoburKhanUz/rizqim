// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data212.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data212 _$Data212FromJson(Map<String, dynamic> json) => Data212(
  extras: (json['extras'] as List<dynamic>)
      .map((e) => Extras.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data212ToJson(Data212 instance) => <String, dynamic>{
  'extras': instance.extras,
};
