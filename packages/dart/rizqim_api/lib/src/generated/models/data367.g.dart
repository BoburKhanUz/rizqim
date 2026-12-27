// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data367.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data367 _$Data367FromJson(Map<String, dynamic> json) => Data367(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data367ToJson(Data367 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};
