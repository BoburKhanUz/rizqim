// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'links.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Links _$LinksFromJson(Map<String, dynamic> json) => Links(
  terms: json['terms'] as String,
  privacy: json['privacy'] as String,
  deleteAccount: json['delete_account'] as String,
  support: json['support'] as String,
);

Map<String, dynamic> _$LinksToJson(Links instance) => <String, dynamic>{
  'terms': instance.terms,
  'privacy': instance.privacy,
  'delete_account': instance.deleteAccount,
  'support': instance.support,
};
