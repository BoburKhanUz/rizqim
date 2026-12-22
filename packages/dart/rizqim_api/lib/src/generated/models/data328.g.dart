// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data328.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data328 _$Data328FromJson(Map<String, dynamic> json) => Data328(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data328ToJson(Data328 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};
