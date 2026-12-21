// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data309.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data309 _$Data309FromJson(Map<String, dynamic> json) => Data309(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data309ToJson(Data309 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};
