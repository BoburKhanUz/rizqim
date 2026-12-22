// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data123.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data123 _$Data123FromJson(Map<String, dynamic> json) => Data123(
  driver: json['driver'] as String?,
  tin: json['tin'] as String?,
  tinSet: json['tin_set'] as bool,
  tills: (json['tills'] as List<dynamic>)
      .map((e) => Tills.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data123ToJson(Data123 instance) => <String, dynamic>{
  'driver': instance.driver,
  'tin': instance.tin,
  'tin_set': instance.tinSet,
  'tills': instance.tills,
};
