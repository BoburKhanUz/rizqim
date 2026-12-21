// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// T3 step 21: the channels a store may pick for its own campaigns (a subset of CampaignChannel: no Telegram ads and no public-site campaigns, which are RIZQIM's).
///
@JsonEnum()
enum OwnerCampaignChannel {
  @JsonValue('store_qr')
  storeQr('store_qr'),
  @JsonValue('instagram')
  instagram('instagram'),
  @JsonValue('flyer')
  flyer('flyer'),
  @JsonValue('influencer')
  influencer('influencer'),
  @JsonValue('other')
  other('other'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const OwnerCampaignChannel(this.json);

  factory OwnerCampaignChannel.fromJson(String json) =>
      values.firstWhere((e) => e.json == json, orElse: () => $unknown);

  final String? json;
  String toJson() {
    final value = json;
    if (value == null) {
      throw StateError(
        'Cannot convert enum value with null JSON representation to String. '
        'This usually happens for \$unknown or @JsonValue(null) entries.',
      );
    }
    return value as String;
  }

  @override
  String toString() => json?.toString() ?? super.toString();

  /// Returns all defined enum values excluding the $unknown value.
  static List<OwnerCampaignChannel> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
