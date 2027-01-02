// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data216.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data216 _$Data216FromJson(Map<String, dynamic> json) => Data216(
  driver: json['driver'] as String?,
  tin: json['tin'] as String?,
  tinSet: json['tin_set'] as bool,
  tills: (json['tills'] as List<dynamic>)
      .map((e) => Tills.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data216ToJson(Data216 instance) => <String, dynamic>{
  'driver': instance.driver,
  'tin': instance.tin,
  'tin_set': instance.tinSet,
  'tills': instance.tills,
};
