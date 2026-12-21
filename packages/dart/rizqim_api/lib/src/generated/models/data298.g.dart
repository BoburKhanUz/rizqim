// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data298.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data298 _$Data298FromJson(Map<String, dynamic> json) => Data298(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data298ToJson(Data298 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};
