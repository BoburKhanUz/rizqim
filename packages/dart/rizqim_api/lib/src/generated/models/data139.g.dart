// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data139.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data139 _$Data139FromJson(Map<String, dynamic> json) => Data139(
  driver: json['driver'] as String?,
  tin: json['tin'] as String?,
  tinSet: json['tin_set'] as bool,
  tills: (json['tills'] as List<dynamic>)
      .map((e) => Tills.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data139ToJson(Data139 instance) => <String, dynamic>{
  'driver': instance.driver,
  'tin': instance.tin,
  'tin_set': instance.tinSet,
  'tills': instance.tills,
};
