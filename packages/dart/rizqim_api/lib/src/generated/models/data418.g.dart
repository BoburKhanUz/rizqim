// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data418.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data418 _$Data418FromJson(Map<String, dynamic> json) => Data418(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data418ToJson(Data418 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};
